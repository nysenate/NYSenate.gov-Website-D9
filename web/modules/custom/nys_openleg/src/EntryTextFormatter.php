<?php

namespace Drupal\nys_openleg;

use Drupal\Component\Utility\Html;

/**
 * Formats raw OpenLeg entry text as HTML.
 *
 * OpenLeg returns statute text in the LBDC print layout: lines hard-wrapped
 * at ~72 characters, separated by a literal "\n" (backslash + n), with a new
 * paragraph marked by two leading spaces. This class reflows prose into
 * paragraphs and keeps blocks whose whitespace carries meaning (tables, forms,
 * tables of contents, centered headings) exactly as written, in <pre>.
 *
 * Structure is never inferred beyond that: tables are not converted to
 * <table>, and lists such as (a), (iv) are left as plain paragraphs.
 *
 * Container entries (chapter, article, title, part...) are a heading plus a
 * table of contents. Those are parsed in "contents" mode instead: one line
 * per entry, wrapped titles joined, following the source's hanging indent.
 *
 * Output elements, all text escaped:
 * - <p>: a paragraph, or a plain line in contents mode.
 * - <p class="nys-openleg-entry-note">: a "* NB" effective-date note.
 * - <pre class="nys-openleg-entry-pre">: a block kept as written.
 * - <p class="nys-openleg-entry-heading">: a centered heading, e.g. the
 *   title of a statutory form, or "ARTICLE 4" in contents.
 * - <ul class="nys-openleg-entry-toc" role="list">: a run of contents
 *   entries, one <li> each. A nested entry (EDN: Article > Part > Subpart)
 *   is in a <ul role="list"> inside its parent's <li>. When the contents
 *   have a column of section numbers (COM), the entry ends with
 *   <span class="nys-openleg-entry-toc-ref">§ N</span>.
 */
class EntryTextFormatter {

  /**
   * The docType of a section. Every other docType is a container.
   */
  const string SECTION = 'SECTION';

  /**
   * Matches the label that starts a contents entry.
   *
   * Examples: "Article 31.", "        32.", "    2-A    ", "Section 601.",
   * "          100.", "Part I-", "  Subpart II - ", "18-A.", and repeated
   * numbers "630-d*2.", "130*    " (TAX A22, EDN). The type word is
   * case-sensitive, so all-caps headings ("ARTICLE 4") don't match.
   * Named groups: word (optional type word), num (the number).
   */
  const string CONTENTS_LABEL = '/^ *(?:(?<word>Article|Section|Part|Subpart|Subarticle|Title|Chapter) +)?(?<num>\d+(?:-[0-9A-Za-z]+)*(?:\*\d*)?|(?<=[a-z] )[IVXLC]+(?:-[A-Z0-9](?![a-z]))?)(?:\.(?= )| {2,}(?=\S)| +- |-(?=[A-Z]))/';

  /**
   * Matches a section number at the end of a contents line.
   *
   * Examples: " 1", " 181-c", " 181-c*2". Group 1 is the number, group 2
   * its leading digits, whose end column lines up down the page.
   */
  const string CONTENTS_REF = '/ ((\d+)(?:-[0-9a-z]+)*(?:\*\d+)?)$/';

  /**
   * The fewest lines that make a column of section numbers.
   */
  const int MIN_REF_LINES = 3;

  /**
   * Opening phrases of an enacting clause line. Each starts a new line.
   */
  const string ENACTING_CLAUSE = '/^(?:Became a law|Passed|The People of the State)/';

  /**
   * The center column of the 72-character print layout.
   */
  const int CENTER_COLUMN = 36;

  /**
   * The smallest indent of a centered heading inside a section.
   */
  const int MIN_HEADING_INDENT = 10;

  /**
   * The line separator used by OpenLeg: a literal backslash followed by "n".
   */
  const string LINE_SEPARATOR = '\n';

  /**
   * Whether to detect paragraphs that start at column 0.
   *
   * A few entries start a paragraph without the usual two-space indent (e.g.
   * ABC 51 "Notwithstanding...", GOB 5-1513 "(b) DESIGNATION..."). When
   * enabled, a column-0 line starts a new paragraph if the previous line is
   * short and ends a sentence. Across the spike samples this found 14 real
   * paragraphs and no false splits. If it misfires, turning it off only
   * merges those paragraphs into the one before.
   */
  const bool COLUMN_ZERO_PARAGRAPHS = TRUE;

  /**
   * Previous-line length under which a column-0 line may start a paragraph.
   */
  const int COLUMN_ZERO_MAX_PREVIOUS = 60;

  /**
   * Matches a list or subdivision label at the start of a line.
   *
   * Examples: "(a)", "(iv)", "(A)", "(b-1)", "1.", "3-a.", "g.".
   */
  const string ENUMERATOR = '/^ *(?:\* +)?(?:\([0-9A-Za-z]{1,6}(?:-[0-9A-Za-z]+)?\)|[0-9]+(?:-[a-z]+)?\.|[a-z]{1,2}\.) /';

  /**
   * Formats raw entry text as HTML.
   *
   * @param string $raw
   *   The raw text from OpenLeg, i.e. Statute::text(TRUE).
   * @param string $doc_type
   *   The entry's docType from OpenLeg (SECTION, ARTICLE, CHAPTER...).
   *
   * @return string
   *   Safe HTML.
   */
  public function format(string $raw, string $doc_type = self::SECTION): string {
    $html = [];
    // Consecutive contents entries, rendered together as one list.
    $toc = [];
    foreach ($this->parse($raw, $doc_type) as $block) {
      if ($block['type'] === 'toc') {
        $toc[] = $block;
        continue;
      }
      if ($toc) {
        $html[] = $this->formatContentsList($toc);
        $toc = [];
      }
      $text = Html::escape($block['text']);
      $html[] = match ($block['type']) {
        'pre' => '<pre class="nys-openleg-entry-pre">' . $text . '</pre>',
        'note' => '<p class="nys-openleg-entry-note">' . $text . '</p>',
        'heading' => '<p class="nys-openleg-entry-heading">' . $text . '</p>',
        default => '<p>' . $text . '</p>',
      };
    }
    if ($toc) {
      $html[] = $this->formatContentsList($toc);
    }
    return implode("\n", $html);
  }

  /**
   * Formats a run of contents entries as nested lists.
   *
   * A deeper entry opens a list inside the entry above it. The parser never
   * skips a level, but if it did, the entry would nest only one level down.
   *
   * @param array $blocks
   *   Consecutive 'toc' blocks, see parse().
   *
   * @return string
   *   Safe HTML: a <ul>, with role="list" since the theme removes bullets,
   *   which makes Safari/VoiceOver drop the list semantics.
   */
  protected function formatContentsList(array $blocks): string {
    $html = [];
    // The number of open lists.
    $depth = 0;
    foreach ($blocks as $block) {
      $level = max(1, min($block['level'], $depth + 1));
      if ($level > $depth) {
        $html[] = $depth ? '<ul role="list">' : '<ul class="nys-openleg-entry-toc" role="list">';
        $depth++;
      }
      else {
        $html[] = '</li>';
        for (; $depth > $level; $depth--) {
          $html[] = '</ul>';
          $html[] = '</li>';
        }
      }
      $text = Html::escape($block['text']);
      if (isset($block['ref'])) {
        $text .= ' <span class="nys-openleg-entry-toc-ref">§ ' . Html::escape($block['ref']) . '</span>';
      }
      $html[] = '<li>' . $text;
    }
    $html[] = '</li>';
    for (; $depth > 1; $depth--) {
      $html[] = '</ul>';
      $html[] = '</li>';
    }
    $html[] = '</ul>';
    return implode("\n", $html);
  }

  /**
   * Formats a search highlight snippet as inline HTML.
   *
   * Snippets are fragments of the raw text, cut mid-line, with the search
   * terms wrapped in <em> by OpenLeg. Line breaks are joined with a space and
   * runs of spaces collapse to one. Everything except <em> is escaped.
   *
   * A fragment can start right after the backslash of a "\n", leaving a
   * stray "n" on its first word (e.g. "nwith respect to"). That can't be told
   * apart from a word that starts with "n", so it is left as is.
   *
   * @param string $snippet
   *   One highlight fragment from OpenLeg search results.
   *
   * @return string
   *   Safe inline HTML; only <em> elements.
   */
  public function formatSnippet(string $snippet): string {
    $parts = preg_split('#(</?em>)#i', $snippet, -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = '';
    foreach ($parts as $part) {
      if (preg_match('#^<(/?)em>$#i', $part, $m)) {
        $html .= '<' . $m[1] . 'em>';
        continue;
      }
      // A fragment may also end on the backslash of a "\n".
      $text = str_replace(self::LINE_SEPARATOR, ' ', rtrim($part, '\\'));
      $html .= Html::escape(preg_replace('/\s+/', ' ', $text));
    }
    return trim($html);
  }

  /**
   * Splits raw entry text into typed blocks.
   *
   * @param string $raw
   *   The raw text from OpenLeg.
   * @param string $doc_type
   *   The entry's docType from OpenLeg.
   *
   * @return array
   *   A list of blocks, each an array with keys:
   *   - type: 'p', 'note' or 'pre' for sections; 'p', 'heading' or 'toc' for
   *     containers.
   *   - text: the unescaped text. For 'pre', lines are joined with "\n".
   *   - level: for 'toc' only, the nesting level, starting at 1.
   *   - ref: for 'toc' only, when the contents have a column of section
   *     numbers (COM): the section the entry starts at.
   */
  public function parse(string $raw, string $doc_type = self::SECTION): array {
    if (trim(str_replace(self::LINE_SEPARATOR, '', $raw)) === '') {
      return [];
    }

    $lines = array_map('rtrim', explode(self::LINE_SEPARATOR, $raw));
    if (strtoupper($doc_type) !== self::SECTION) {
      return $this->parseContents($lines);
    }
    $deep_runs = $this->findPreformattedRuns($lines);
    $blocks = [];
    // Lines of the block being built, and its type ('p' or 'pre').
    $current = [];
    $current_type = NULL;
    // TRUE while inside a list whose items are indented 4+ spaces, where
    // continuation lines are indented 2 (TAX 1201).
    $hanging = FALSE;

    foreach ($lines as $i => $line) {
      if (trim($line) === '') {
        // A blank line ends a paragraph but is kept inside a <pre> block.
        if ($current_type === 'pre') {
          $current[] = $line;
        }
        else {
          $this->flush($blocks, $current, $current_type);
          $hanging = FALSE;
        }
        continue;
      }

      // A column-0 line between two preformatted lines stays in the block,
      // e.g. a table row whose columns are only one space apart (TAX 601:
      // "Over $300,000 but not over $2,000,000 $19,016 plus...").
      $next_is_pre = isset($lines[$i + 1]) && $this->isPreformatted($lines[$i + 1]);
      $sandwiched = $current_type === 'pre'
        && $this->indent($line) === 0
        && $next_is_pre;
      // A column-0 line after "...as follows:" and right before a table is
      // the first line of a wrapped table header (TAX 601: "If the New York
      // taxable" / "income is:      The tax is:").
      $header_start = $current_type !== 'pre'
        && $this->indent($line) === 0
        && $next_is_pre
        && str_ends_with($lines[$i - 1] ?? '', ':');

      if ($sandwiched || $header_start || isset($deep_runs[$i]) || $this->isPreformatted($line)) {
        if ($current_type !== 'pre') {
          $this->flush($blocks, $current, $current_type);
          $current_type = 'pre';
          $hanging = FALSE;
        }
        $current[] = $line;
        continue;
      }

      // Prose line.
      $indent = $this->indent($line);
      $is_enum = (bool) preg_match(self::ENUMERATOR, $line);
      $previous = $lines[$i - 1] ?? '';

      if ($current_type !== 'p') {
        $start = TRUE;
      }
      elseif ($indent >= 4) {
        // Only enumerated lines get here (others are preformatted).
        $start = TRUE;
      }
      elseif ($indent >= 2) {
        $start = !($hanging && !$is_enum);
      }
      else {
        $start = static::COLUMN_ZERO_PARAGRAPHS
          && $this->looksLikeColumnZeroParagraph($line, $previous);
      }

      if ($start) {
        $this->flush($blocks, $current, $current_type);
        $current_type = 'p';
        if ($indent >= 4) {
          $hanging = TRUE;
        }
        elseif ($indent >= 2) {
          $hanging = FALSE;
        }
      }
      $current[] = $line;
    }
    $this->flush($blocks, $current, $current_type);

    return $blocks;
  }

  /**
   * Parses a container's text: headings, an optional preamble, contents.
   *
   * Each line is, in order of precedence:
   * - a continuation, if the entry above doesn't end in "." ")" or ":" yet;
   * - a contents entry, if it starts with a label ("51.", "Part I -");
   * - a new line, if it opens an enacting clause sentence ("Became a law");
   * - a continuation of the entry or line above, if that one doesn't end in
   *   "." ")" or ":" yet. Headings never take continuations;
   * - a heading, if it's centered on the 72-character layout;
   * - otherwise a new plain line.
   *
   * Runs of spaces collapse to one, so "51.   Brewer's license." becomes
   * "51. Brewer's license.". Nesting comes from the label's column: a label
   * further right than the one above nests under it. A type word at column 0
   * ("Article 31.") is a column header, so its number's column counts.
   *
   * @param string[] $lines
   *   The entry's lines.
   *
   * @return array
   *   Blocks, see parse().
   */
  protected function parseContents(array $lines): array {
    $blocks = [];
    // Label columns of the open entries, outermost first.
    $stack = [];
    $refs = $this->findContentsRefs($lines);

    foreach ($lines as $i => $line) {
      // Take the section number column off first: it ends the entry.
      $ref = NULL;
      if (isset($refs[$i])) {
        $ref = $refs[$i];
        $line = rtrim(substr($line, 0, -strlen($ref)));
      }
      $text = trim($line);
      if ($text === '') {
        continue;
      }
      $text = preg_replace('/ {2,}/', ' ', $text);
      $indent = $this->indent($line);
      $last = count($blocks) - 1;
      $previous = $blocks[$last] ?? NULL;

      // An unfinished entry continues, even onto a line that looks like a
      // label (ABC: "(§§" then "30-36.)").
      if ($previous
        && $previous['type'] === 'toc'
        && !isset($previous['ref'])
        && !preg_match('/[.):]$/', $previous['text'])) {
        $blocks[$last]['text'] .= ' ' . $text;
        if ($ref !== NULL) {
          $blocks[$last]['ref'] = $ref;
        }
        continue;
      }

      // A contents entry.
      if (preg_match(self::CONTENTS_LABEL, $line, $match, PREG_OFFSET_CAPTURE)) {
        $has_word = ($match['word'][1] ?? -1) >= 0 && $match['word'][0] !== '';
        $column = ($has_word && $indent === 0) ? $match['num'][1] : $indent;
        while ($stack && $column <= end($stack)) {
          array_pop($stack);
        }
        $stack[] = $column;
        $block = ['type' => 'toc', 'text' => $text, 'level' => count($stack)];
        if ($ref !== NULL) {
          $block['ref'] = $ref;
        }
        $blocks[] = $block;
        continue;
      }

      if (!preg_match(self::ENACTING_CLAUSE, $text)) {
        $centered = $this->isCentered($line, 6);
        $open = $previous
          && $previous['type'] !== 'heading'
          && !preg_match('/[.):]$/', $previous['text']);
        // A centered line after a plain line is a heading, but after an
        // entry it's a wrapped title that happens to sit mid-line.
        if ($open && !($centered && $previous['type'] !== 'toc')) {
          $blocks[$last]['text'] .= ' ' . $text;
          continue;
        }
        if ($centered) {
          $blocks[] = ['type' => 'heading', 'text' => $text];
          $stack = [];
          continue;
        }
      }

      $blocks[] = ['type' => 'p', 'text' => $text];
      $stack = [];
    }

    return $blocks;
  }

  /**
   * Finds a column of section numbers at the right of a contents list.
   *
   * Some contents end each entry with the section it starts at, instead of
   * a citation in parentheses (COM: "1.  Short title; definitions    1").
   * The numbers are right-aligned, so their leading digits end on the same
   * column. Only that column counts, and only if enough lines share it, so
   * a title that happens to end in a number isn't cut.
   *
   * @param string[] $lines
   *   The entry's lines.
   *
   * @return array
   *   Section numbers, keyed by line index.
   */
  protected function findContentsRefs(array $lines): array {
    $found = [];
    foreach ($lines as $i => $line) {
      if (preg_match(self::CONTENTS_REF, $line, $m, PREG_OFFSET_CAPTURE)) {
        $found[$i] = [$m[1][0], $m[2][1] + strlen($m[2][0])];
      }
    }
    if (!$found) {
      return [];
    }
    $columns = array_count_values(array_column($found, 1));
    arsort($columns);
    $column = array_key_first($columns);
    if ($columns[$column] < self::MIN_REF_LINES) {
      return [];
    }
    $found = array_filter($found, fn($f) => $f[1] === $column);
    return array_map(fn($f) => $f[0], $found);
  }

  /**
   * Finds labelled lines that belong to an indented layout block.
   *
   * A run of consecutive lines indented 4+ spaces is either a hanging list
   * (every line starts with a label, continuation lines are indented 2, as
   * in TAX 1201) or form layout where labelled and unlabelled lines share
   * the same indent (GOB 5-1513 "(1) Initial the bracket..."). In the second
   * case the labelled lines must stay in the <pre> block with the rest.
   *
   * @param string[] $lines
   *   The entry's lines.
   *
   * @return array
   *   Line indexes (as keys) that must be treated as preformatted.
   */
  protected function findPreformattedRuns(array $lines): array {
    $result = [];
    $run = [];
    // A trailing sentinel closes the last run.
    foreach ([...$lines, ''] as $i => $line) {
      if (trim($line) !== '' && $this->indent($line) >= 4) {
        $run[] = $i;
        continue;
      }
      $has_layout = array_filter($run, fn($j) => !preg_match(self::ENUMERATOR, $lines[$j]));
      if ($has_layout) {
        $result += array_fill_keys($run, TRUE);
      }
      $run = [];
    }
    return $result;
  }

  /**
   * Checks if a line's whitespace is meaningful and must be kept.
   */
  protected function isPreformatted(string $line): bool {
    // An inner gap of 3+ spaces: table columns, TOC rows, aligned labels.
    if (preg_match('/\S {3,}\S/', $line)) {
      return TRUE;
    }
    // Fill-in blanks on forms.
    if (preg_match('/_{4,}/', $line)) {
      return TRUE;
    }
    // Indented 4+ without a list label: wrapped table cells, centered
    // headings, form captions and checkboxes.
    return $this->indent($line) >= 4 && !preg_match(self::ENUMERATOR, $line);
  }

  /**
   * Checks if a column-0 line should start a new paragraph.
   */
  protected function looksLikeColumnZeroParagraph(string $line, string $previous): bool {
    $previous = trim($previous);
    return strlen($previous) < static::COLUMN_ZERO_MAX_PREVIOUS
      // Ends a sentence, but not with a dot-leader blank ("all ..........").
      && preg_match('/[^.\s][.:]$/', $previous)
      && preg_match('/^(?:[A-Z]|\()/', $line);
  }

  /**
   * Adds the block being built to the list of blocks, then resets it.
   */
  protected function flush(array &$blocks, array &$current, ?string &$type): void {
    if ($current) {
      if ($type === 'pre') {
        // Centered lines that open a block are headings, e.g. the title of
        // a statutory form (GOB 5-1513) or "SCHEDULE A." (RPP 258). Only at
        // the start: mid-table cells can sit near the center (TAX 601).
        while ($current && $this->isCentered($current[0], self::MIN_HEADING_INDENT)) {
          $blocks[] = ['type' => 'heading', 'text' => trim(array_shift($current))];
        }
        if ($current) {
          $blocks[] = ['type' => 'pre', 'text' => $this->dedent($current)];
        }
      }
      else {
        $text = implode(' ', array_map('trim', $current));
        $blocks[] = [
          'type' => str_starts_with($text, '* NB ') ? 'note' : 'p',
          'text' => $text,
        ];
      }
    }
    $current = [];
    $type = NULL;
  }

  /**
   * Checks if a line is centered on the 72-character print layout.
   *
   * @param string $line
   *   The line, with its leading spaces.
   * @param int $min_indent
   *   The smallest indent that counts. Short indented lines can sit near
   *   the center by chance (GOB 5-1513's 6-space form lines).
   */
  protected function isCentered(string $line, int $min_indent): bool {
    $text = trim($line);
    $indent = $this->indent($line);
    return $text !== ''
      && $indent >= $min_indent
      && !preg_match('/\S {3,}\S|_{4,}/', $text)
      && abs($indent + mb_strlen($text) / 2 - self::CENTER_COLUMN) <= 4;
  }

  /**
   * Removes the indent shared by all non-blank lines of a block.
   */
  protected function dedent(array $lines): string {
    $indents = array_map(
      [$this, 'indent'],
      array_filter($lines, fn($l) => trim($l) !== '')
    );
    $shared = $indents ? min($indents) : 0;
    return implode("\n", array_map(fn($l) => substr($l, $shared), $lines));
  }

  /**
   * Counts the leading spaces of a line.
   */
  protected function indent(string $line): int {
    return strlen($line) - strlen(ltrim($line, ' '));
  }

}
