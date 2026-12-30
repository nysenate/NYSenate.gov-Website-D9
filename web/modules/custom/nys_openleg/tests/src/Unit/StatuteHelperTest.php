<?php

namespace Drupal\Tests\nys_openleg\Unit;

use Drupal\nys_openleg\StatuteHelper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the statute helper.
 */
#[CoversClass(StatuteHelper::class)]
class StatuteHelperTest extends UnitTestCase {

  /**
   * Tests that plain words are all required, and query syntax is preserved.
   */
  #[DataProvider('searchTerms')]
  public function testBuildSearchQuery(string $term, string $expected): void {
    $this->assertSame($expected, StatuteHelper::buildSearchQuery($term));
  }

  /**
   * Provides search terms and the expected queries.
   */
  public static function searchTerms(): array {
    return [
      'empty' => ['', ''],
      'one word' => ['alcohol', 'alcohol'],
      'plain words' => ['declaration of policy', 'declaration AND of AND policy'],
      'extra whitespace' => ["  declaration \t policy ", 'declaration AND policy'],
      'lowercase operators are words' => ['safe and sound', 'safe AND and AND sound'],
      'operator inside a word' => ['ORDER NOTICE', 'ORDER AND NOTICE'],
      'hyphen and decimal' => ['drug-free 70.02', 'drug-free AND 70.02'],
      'standalone symbols' => ['§ 1001 & - policy', '1001 AND policy'],
      'only symbols' => ['§ &', '§ &'],
      'non-ASCII' => ['café law', 'café AND law'],
      'curly apostrophe' => ['driver’s license', "driver's AND license"],
      'phrase' => ['"declaration of policy"', '"declaration of policy"'],
      'curly quotes' => ['“declaration of policy”', '"declaration of policy"'],
      'explicit operator' => ['declaration OR policy', 'declaration OR policy'],
      'malformed operator' => ['alcohol AND', 'alcohol AND'],
      'field' => ['docType:ARTICLE alcohol', 'docType:ARTICLE alcohol'],
      'wildcard' => ['alco* tax', 'alco* tax'],
      'exclusion' => ['alcohol -tax', 'alcohol -tax'],
      'slash' => ['and/or owner', 'and/or owner'],
      'backslash' => ['a\\b c', 'a\\b c'],
    ];
  }

}
