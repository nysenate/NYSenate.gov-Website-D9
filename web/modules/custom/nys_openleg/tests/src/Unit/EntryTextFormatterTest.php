<?php

namespace Drupal\Tests\nys_openleg\Unit;

use Drupal\nys_openleg\EntryTextFormatter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests reflowing of raw OpenLeg entry text.
 *
 * Fixtures in tests/fixtures/entry-text are raw API text (Statute::text(TRUE))
 * for the sections collected in the reflow spike.
 */
#[CoversClass(EntryTextFormatter::class)]
class EntryTextFormatterTest extends UnitTestCase {

  /**
   * The formatter under test.
   */
  protected EntryTextFormatter $formatter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->formatter = new EntryTextFormatter();
  }

  /**
   * Parses a fixture into blocks.
   */
  protected function parseFixture(string $name): array {
    $dir = __DIR__ . '/../../fixtures/entry-text/';
    $doc_types = json_decode(file_get_contents($dir . 'doctypes.json'), TRUE);
    $raw = file_get_contents($dir . $name . '.txt');
    return $this->formatter->parse($raw, $doc_types[$name]);
  }

  /**
   * Gets the text of each block of a given type.
   */
  protected function textsOfType(array $blocks, string $type): array {
    return array_values(array_column(array_filter($blocks, fn($b) => $b['type'] === $type), 'text'));
  }

  /**
   * Finds the first block whose text contains a string.
   */
  protected function findBlock(array $blocks, string $needle): array {
    foreach ($blocks as $block) {
      if (str_contains($block['text'], $needle)) {
        return $block;
      }
    }
    $this->fail("No block contains '$needle'.");
  }

  /**
   * Empty input produces no output.
   */
  #[DataProvider('providerEmpty')]
  public function testEmpty(string $raw): void {
    $this->assertSame([], $this->formatter->parse($raw));
    $this->assertSame('', $this->formatter->format($raw));
  }

  /**
   * Data provider for testEmpty().
   */
  public static function providerEmpty(): array {
    return [[''], ['   '], ['\n\n  ']];
  }

  /**
   * Hard-wrapped lines join; a two-space indent starts a paragraph.
   */
  public function testProse(): void {
    $blocks = $this->parseFixture('GMU_99-B');
    $this->assertCount(2, $blocks);
    $this->assertSame(['p', 'p'], array_column($blocks, 'type'));
    $this->assertStringStartsWith('§ 99-b. Receipts for money received; records of money disbursed by check.', $blocks[0]['text']);
    $this->assertStringStartsWith('2. Whenever, pursuant to law,', $blocks[1]['text']);
    $this->assertStringNotContainsString('\n', $blocks[1]['text']);
  }

  /**
   * Lines starting "* NB" become notes; starred paragraphs stay plain.
   */
  public function testNotes(): void {
    $blocks = $this->parseFixture('PEN_70.00');
    $notes = array_values(array_filter($blocks, fn($b) => $b['type'] === 'note'));
    $this->assertSame([
      '* NB Effective until September 1, 2027',
      '* NB Effective September 1, 2027',
      '* NB Repealed September 1, 2027',
    ], array_column($notes, 'text'));
    $this->assertSame('p', $this->findBlock($blocks, '* 6. Determinate sentence.')['type']);
  }

  /**
   * Every row of a rate table, including wrapped cells, stays in one block.
   */
  public function testRateTable(): void {
    $blocks = $this->parseFixture('TAX_601');
    $table = $this->findBlock($blocks, 'Not over $16,000');
    $this->assertSame('pre', $table['type']);
    $lines = explode("\n", $table['text']);
    $this->assertSame('If the New York taxable income is:    The tax is:', $lines[0]);
    // A row whose columns are only one space apart.
    $this->assertContains('Over $300,000 but not over $2,000,000 $19,016 plus 6.85% of excess over', $lines);
    $this->assertSame('                                      $2,000,000', end($lines));

    // A header wrapped onto two lines stays with its table.
    $table = $this->findBlock($blocks, "If the New York taxable\nincome is:");
    $this->assertSame('pre', $table['type']);
    $this->assertStringStartsWith("If the New York taxable\nincome is:", $table['text']);
    $this->assertStringNotContainsString('If the New York taxable', $this->findBlock($blocks, 'eighty-nine and before nineteen hundred ninety-five:')['text']);
  }

  /**
   * A small inline table is kept; a hanging-indent list reflows.
   */
  public function testInlineTableAndHangingList(): void {
    $blocks = $this->parseFixture('TAX_1201');
    $table = $this->findBlock($blocks, 'fibre and paperboard');
    $this->assertSame('pre', $table['type']);
    $this->assertStringContainsString('1ø', $table['text']);

    $item = $this->findBlock($blocks, '(A) Paperboard and fibre containers');
    $this->assertSame('p', $item['type']);
    $this->assertSame('(A) Paperboard and fibre containers: eighty per cent, if made of boxboard; thirty per cent if made of foodboard, fibre or containerboard.', $item['text']);
    $this->assertSame('p', $this->findBlock($blocks, '(B) Metal containers')['type']);
  }

  /**
   * An indented table is dedented.
   */
  public function testDedent(): void {
    $raw = 'follows:\n          Region      Index\n          Capital     1.124\n  2. Next.';
    $blocks = $this->formatter->parse($raw);
    $this->assertSame(['p', 'pre', 'p'], array_column($blocks, 'type'));
    $this->assertSame("Region      Index\nCapital     1.124", $blocks[1]['text']);
  }

  /**
   * Form blanks, captions and labelled lines in a form block stay together.
   */
  public function testForm(): void {
    $blocks = $this->parseFixture('GOB_5-1513');
    $blank = $this->findBlock($blocks, 'hereby appoint:');
    $this->assertSame('pre', $blank['type']);
    $this->assertStringContainsString("hereby appoint:\n      name and address of principal", $blank['text']);

    $grant = $this->findBlock($blocks, '(1) Initial the bracket');
    $this->assertSame('pre', $grant['type']);
    $this->assertStringContainsString('( ) (A) real estate transactions;', $grant['text']);
    $this->assertStringContainsString('letters______.', $grant['text']);
  }

  /**
   * Centered lines opening a block are headings; mid-table ones are not.
   */
  public function testSectionHeadings(): void {
    $blocks = $this->parseFixture('GOB_5-1513');
    $this->assertSame(['"POWER OF ATTORNEY NEW YORK STATUTORY SHORT FORM'], $this->textsOfType($blocks, 'heading'));
    $this->assertStringStartsWith('(a) CAUTION TO THE PRINCIPAL:', $this->findBlock($blocks, 'CAUTION TO THE PRINCIPAL')['text']);

    $blocks = $this->parseFixture('RPP_258');
    $headings = $this->textsOfType($blocks, 'heading');
    $this->assertCount(36, $headings);
    $this->assertSame(['SCHEDULE A.', 'DEED WITH FULL COVENANTS.'], array_slice($headings, 0, 2));
    $label = $this->findBlock($blocks, 'Statutory Form A.');
    $this->assertSame('pre', $label['type']);

    // "minus $107,650" sits near the center but is a wrapped table cell.
    $blocks = $this->parseFixture('TAX_601');
    $this->assertSame([], $this->textsOfType($blocks, 'heading'));
    $this->assertStringContainsString('minus $107,650', $this->findBlock($blocks, 'minus $107,650')['text']);
    $this->assertSame('pre', $this->findBlock($blocks, 'minus $107,650')['type']);
  }

  /**
   * A column-0 paragraph after a short sentence-ending line is split.
   */
  public function testColumnZeroParagraphs(): void {
    $blocks = $this->parseFixture('ABC_51');
    $this->assertStringStartsWith('Notwithstanding any other provision of law', $this->findBlock($blocks, 'Notwithstanding any other provision of law, the licensed brewer')['text']);

    $blocks = $this->parseFixture('GOB_5-1513');
    $this->assertStringStartsWith('(j) COMPENSATION OF AGENT(S):', $this->findBlock($blocks, '(j) COMPENSATION')['text']);

    // A dot-leader blank does not end a sentence.
    $blocks = $this->parseFixture('RPP_258');
    $this->assertNotEmpty(array_filter($blocks, fn($b) => preg_match('/assigns forever, all \.+ \(description\)/', $b['text'])));
  }

  /**
   * A container's contents become one line per entry, wrapped titles joined.
   */
  public function testContents(): void {
    $blocks = $this->parseFixture('ABC_A4');
    $this->assertSame(['ARTICLE 4', 'SPECIAL PROVISIONS RELATING TO BEER'], $this->textsOfType($blocks, 'heading'));
    $entries = $this->textsOfType($blocks, 'toc');
    $this->assertCount(17, $entries);
    $this->assertSame('Section 50. Kinds of licenses.', $entries[0]);
    $this->assertSame("51. Brewer's license.", $entries[1]);
    $this->assertSame('55-a. License to sell beer at retail, in certain counties, for consumption at baseball parks, race tracks and outdoor athletic fields and stadia where admission fees are charged, in operation for certain periods of the year.', $entries[10]);
    $this->assertSame([1], array_values(array_unique(array_column($blocks, 'level'))));

    // The same text as a section keeps the list as a layout block.
    $raw = file_get_contents(__DIR__ . '/../../fixtures/entry-text/ABC_A4.txt');
    $this->assertSame(['heading', 'heading', 'pre'], array_column($this->formatter->parse($raw), 'type'));
  }

  /**
   * Titles wrapped mid-citation join; repeated numbers are entries.
   */
  public function testContentsLabels(): void {
    $entries = $this->textsOfType($this->parseFixture('ABC'), 'toc');
    $this->assertContains('3. Special provisions relating to mead and braggot. (§§ 30-36.)', $entries);
    $this->assertContains('Article 1. Short title; policy of state and purpose of chapter; definitions. (§§ 1-3.)', $entries);

    $blocks = $this->parseFixture('TAX_A22');
    $this->assertContains('630-g*2. Gift for the William B. Hoyt Memorial children and family trust fund.', $this->textsOfType($blocks, 'toc'));
    $this->assertContains('PART II-RESIDENTS', $this->textsOfType($blocks, 'heading'));
    $this->assertSame([], $this->textsOfType($blocks, 'p'));

    // Right-aligned numbers stay at one level.
    $blocks = $this->parseFixture('PEN');
    $this->assertSame([1], array_values(array_unique(array_filter(array_column($blocks, 'level')))));
  }

  /**
   * A column of section numbers ends each entry and is kept apart.
   */
  public function testContentsRefs(): void {
    $blocks = array_values(array_filter($this->parseFixture('COM'), fn($b) => $b['type'] === 'toc'));
    $this->assertCount(41, $blocks);
    $this->assertSame(['type' => 'toc', 'text' => '1. Short title; definitions', 'level' => 1, 'ref' => '1'], $blocks[0]);
    $this->assertSame('5-E*2. Empire state brewery trails program', $blocks[13]['text']);
    $this->assertSame('181-c*2', $blocks[13]['ref']);
    // A long title leaves one space before the number.
    $this->assertSame('6. New York State Economic Development Power Allocation Board', $blocks[15]['text']);
    $this->assertSame('182', $blocks[15]['ref']);
    // A wrapped title takes the number from its last line.
    $this->assertSame('28. Semiconductor Manufacturing Workforce Training Incentive Program', end($blocks)['text']);
    $this->assertSame('501', end($blocks)['ref']);

    // Contents without such a column have no refs.
    foreach (['ABC', 'EDN', 'PEN', 'TAX_A22'] as $name) {
      $this->assertSame([], array_column($this->parseFixture($name), 'ref'), $name);
    }

    $html = $this->formatter->format('  1.  Short title           1\n  2.  Department           10\n  3.  Officers & employees 50', 'ARTICLE');
    $this->assertStringContainsString("<li>3. Officers &amp; employees <span class=\"nys-openleg-entry-toc-ref\">§ 50</span>\n</li>", $html);
  }

  /**
   * Nested parts and subparts get deeper levels.
   */
  public function testContentsNesting(): void {
    $levels = [];
    foreach ($this->parseFixture('EDN') as $block) {
      if ($block['type'] === 'toc') {
        $levels[$block['text']] = $block['level'];
      }
    }
    $this->assertSame(1, $levels['14 New York state higher education services corporation (§§ 651-689.)']);
    $this->assertSame(2, $levels['Part II - Student financial aid (§§ 661--679-i.)']);
    $this->assertSame(3, $levels['Subpart I - General provisions (§§ 661--665-a.)']);
    $this->assertSame(2, $levels['Part III - Student loans (§§ 680--683-b.)']);
    $this->assertSame(1, $levels['14-A New York state college choice tuition savings program (§§ 695--695-g.)']);
    $this->assertSame(2, $levels['Subarticle 1. Introductory summary (§§ 6500--6505-e.)']);

    $levels = array_column($this->parseFixture('EDN_T2'), 'level', 'text');
    $this->assertSame(2, $levels['Part II-District clerk; treasurer; collector (§§ 2121-2130).']);
  }

  /**
   * Contents entries become nested lists, one per run between headings.
   */
  public function testContentsLists(): void {
    $dir = __DIR__ . '/../../fixtures/entry-text/';
    $html = $this->formatter->format(file_get_contents($dir . 'EDN.txt'), 'CHAPTER');
    $dom = new \DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR);
    $xpath = new \DOMXPath($dom);

    // Every nested list is inside a list item, and every list is marked.
    $this->assertSame(0, $xpath->query('//ul[not(@role="list")]')->length);
    $this->assertSame(0, $xpath->query('//ul/ul')->length);
    $this->assertSame(0, $xpath->query('//li[not(parent::ul)]')->length);
    // One item per entry.
    $entries = $this->textsOfType($this->parseFixture('EDN'), 'toc');
    $this->assertSame(count($entries), $xpath->query('//li')->length);

    // Article > Part > Subpart.
    $subpart = $xpath->query('//li[starts-with(., "Subpart I - General provisions")]')->item(0);
    $part = $subpart->parentNode->parentNode;
    $article = $part->parentNode->parentNode;
    $this->assertStringStartsWith('Part II - Student financial aid', $part->textContent);
    $this->assertStringStartsWith('14 New York state higher education services corporation', $article->textContent);
    $this->assertSame('nys-openleg-entry-toc', $article->parentNode->getAttribute('class'));

    // A heading between entries ends one list and starts another.
    $html = $this->formatter->format(file_get_contents($dir . 'TAX_A22.txt'), 'ARTICLE');
    $this->assertGreaterThan(1, substr_count($html, '<ul class="nys-openleg-entry-toc"'));
    $this->assertSame(substr_count($html, '<ul'), substr_count($html, '</ul>'));
    $this->assertSame(substr_count($html, '<li>'), substr_count($html, '</li>'));
  }

  /**
   * A skipped level nests only one level down.
   */
  public function testContentsListSkippedLevel(): void {
    $method = new \ReflectionMethod($this->formatter, 'formatContentsList');
    $html = $method->invoke($this->formatter, [
      ['type' => 'toc', 'text' => 'A', 'level' => 2],
      ['type' => 'toc', 'text' => 'B', 'level' => 3],
      ['type' => 'toc', 'text' => 'C', 'level' => 1],
    ]);
    $this->assertSame(
      "<ul class=\"nys-openleg-entry-toc\" role=\"list\">\n<li>A\n<ul role=\"list\">\n<li>B\n</li>\n</ul>\n</li>\n<li>C\n</li>\n</ul>",
      $html
    );
  }

  /**
   * The enacting clause becomes lines; headings stay separate.
   */
  public function testContentsPreamble(): void {
    $blocks = $this->parseFixture('CCA');
    $this->assertSame([
      'AN ACT to establish a civil court for the city of New York to implement article six of the constitution of the state of New York, approved by the people on the seventh day of November, nineteen hundred sixty-one',
      'Became a law April 24, 1962, with the approval of the Governor.',
      'Passed, by a majority vote, three-fifths being present',
      'The People of the State of New York, represented in Senate and Assembly, do enact as follows:',
    ], $this->textsOfType($blocks, 'p'));
    $this->assertSame(['CHAPTER 693', 'NEW YORK CITY CIVIL COURT ACT'], $this->textsOfType($blocks, 'heading'));
    $this->assertCount(20, $this->textsOfType($blocks, 'toc'));

    $this->assertSame([
      'TITLE H',
      'OFFENSES AGAINST THE PERSON INVOLVING PHYSICAL INJURY,',
      'SEXUAL CONDUCT, RESTRAINT AND INTIMIDATION',
    ], $this->textsOfType($this->parseFixture('PEN_P3TH'), 'heading'));
  }

  /**
   * Output is escaped and uses only the expected markup.
   */
  public function testFormatEscapes(): void {
    $html = $this->formatter->format('  1. A <script>x</script> & "y".\n  * NB Effective now\nA   B');
    $this->assertSame(
      "<p>1. A &lt;script&gt;x&lt;/script&gt; &amp; &quot;y&quot;.</p>\n"
      . "<p class=\"nys-openleg-entry-note\">* NB Effective now</p>\n"
      . '<pre class="nys-openleg-entry-pre">A   B</pre>',
      $html
    );

    $html = $this->formatter->format(str_repeat(' ', 31) . 'ARTICLE 4\nSection 50.   <b>Kinds</b>.\n            Part I - Fees.', 'ARTICLE');
    $this->assertSame(
      "<p class=\"nys-openleg-entry-heading\">ARTICLE 4</p>\n"
      . "<ul class=\"nys-openleg-entry-toc\" role=\"list\">\n"
      . "<li>Section 50. &lt;b&gt;Kinds&lt;/b&gt;.\n"
      . "<ul role=\"list\">\n"
      . "<li>Part I - Fees.\n"
      . "</li>\n"
      . "</ul>\n"
      . "</li>\n"
      . '</ul>',
      $html
    );
  }

  /**
   * Snippets join line breaks, keep <em> and escape everything else.
   */
  public function testFormatSnippet(): void {
    $this->assertSame(
      'may be invested by the comptroller pursuant to section ninety-eight-a of this article, and any <em>income</em>',
      $this->formatter->formatSnippet('may be\ninvested by the comptroller pursuant to section ninety-eight-a of this\narticle, and any <em>income</em>')
    );
    $this->assertSame(
      'a &lt;b&gt;x&lt;/b&gt; &amp; <em>tax</em>-free',
      $this->formatter->formatSnippet('  a <b>x</b>\n  &  <EM>tax</EM>-free\\')
    );
    $this->assertSame('', $this->formatter->formatSnippet(''));
  }

}
