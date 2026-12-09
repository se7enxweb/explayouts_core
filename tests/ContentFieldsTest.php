<?php
/**
 * expLayoutsCoreContentFields: the field values the content service writes, checked without a database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class ContentFieldsTest extends TestCase
{
    private static function article(): array
    {
        return array( 'identifier' => 'article', 'fields' => array(
            'title' => array( 'datatype' => 'ezstring', 'required' => true, 'max_length' => 10, 'options' => array(), 'multiple' => false ),
            'intro' => array( 'datatype' => 'eztext', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'body' => array( 'datatype' => 'ezxmltext', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'count' => array( 'datatype' => 'ezinteger', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'price' => array( 'datatype' => 'ezfloat', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'top' => array( 'datatype' => 'ezboolean', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'tags' => array( 'datatype' => 'ezkeyword', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'link' => array( 'datatype' => 'ezurl', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'mail' => array( 'datatype' => 'ezemail', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'colour' => array( 'datatype' => 'ezselection', 'required' => false, 'max_length' => 0, 'options' => array( 'Red', 'Green' ), 'multiple' => false ),
            'day' => array( 'datatype' => 'ezdate', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
            'image' => array( 'datatype' => 'ezimage', 'required' => false, 'max_length' => 0, 'options' => array(), 'multiple' => false ),
        ) );
    }

    private static function codes( array $result ): array
    {
        return array_map( function ( $e ) { return $e['code'] . ' ' . $e['path']; }, $result['errors'] );
    }

    public function testValuesAreNormalised(): void
    {
        $r = expLayoutsCoreContentFields::check( self::article(), array(
            'title' => 'Spring', 'intro' => "Line one\r\nLine two", 'count' => 12, 'price' => '3.50', 'top' => true,
            'tags' => ' garden , , spring ', 'link' => 'https://example.com|Example', 'mail' => 'info@example.com',
            'colour' => 'Green', 'day' => '2026-12-09', 'body' => '<p>Hi</p>' ), true );
        $this->assertSame( array(), $r['errors'] );
        $this->assertSame( "Line one\nLine two", $r['values']['intro'] );
        $this->assertSame( '12', $r['values']['count'] );
        $this->assertSame( '3.5', $r['values']['price'] );
        $this->assertSame( '1', $r['values']['top'] );
        $this->assertSame( 'garden, spring', $r['values']['tags'] );
        $this->assertSame( (string)strtotime( '2026-12-09' ), $r['values']['day'] );
        $this->assertSame( '<p>Hi</p>', $r['values']['body'] );
        $this->assertSame( array_keys( $r['values'] ), array_values( array_unique( array_keys( $r['values'] ) ) ) );
    }

    public function testBadValuesAreRefusedWithTheirPath(): void
    {
        $r = expLayoutsCoreContentFields::check( self::article(), array(
            'title' => 'Far too long a title', 'count' => '1.5', 'top' => 'yes', 'link' => 'javascript:alert(1)', 'mail' => 'nope',
            'colour' => 'Blue', 'day' => 'tomorrow', 'image' => 'x.png', 'nope' => 'x' ), false );
        $this->assertSame( array( 'invalid_field /fields/title', 'invalid_field /fields/count', 'invalid_field /fields/top', 'unsafe_url /fields/link',
                                  'invalid_field /fields/mail', 'invalid_field /fields/colour', 'invalid_field /fields/day', 'invalid_field /fields/image',
                                  'unknown_field /fields/nope' ), self::codes( $r ) );
    }

    public function testPlainTextHasNoMarkupAndOneLine(): void
    {
        $r = expLayoutsCoreContentFields::check( self::article(), array( 'title' => '<script>x' ), false );
        $this->assertSame( array( 'markup_not_allowed /fields/title' ), self::codes( $r ) );
        $r = expLayoutsCoreContentFields::check( self::article(), array( 'title' => "a\nb" ), false );
        $this->assertSame( array( 'invalid_field /fields/title' ), self::codes( $r ) );
        $r = expLayoutsCoreContentFields::check( self::article(), array( 'title' => 'Tom & Jim' ), false );
        $this->assertSame( array(), $r['errors'] );
        $r = expLayoutsCoreContentFields::check( self::article(), array( 'intro' => "ok\x07" ), false );
        $this->assertSame( array( 'invalid_field /fields/intro' ), self::codes( $r ) );
    }

    public function testRequiredFieldsOnlyWhenCreating(): void
    {
        $this->assertSame( array( 'required_field /fields/title' ), self::codes( expLayoutsCoreContentFields::check( self::article(), array( 'intro' => 'x' ), true ) ) );
        $this->assertSame( array(), expLayoutsCoreContentFields::check( self::article(), array( 'intro' => 'x' ), false )['errors'] );
        $this->assertSame( array( 'required_field /fields/title' ), self::codes( expLayoutsCoreContentFields::check( self::article(), array( 'title' => ' ' ), true ) ) );
    }

    public function testFieldsMustBeAnObject(): void
    {
        $this->assertSame( array( 'invalid_item /fields' ), self::codes( expLayoutsCoreContentFields::check( self::article(), array( 'a', 'b' ), false ) ) );
        $this->assertSame( array( 'invalid_field /fields/intro' ), self::codes( expLayoutsCoreContentFields::check( self::article(), array( 'intro' => array( 'x' ) ), false ) ) );
    }

    public function testMultipleSelection(): void
    {
        $class = self::article();
        $r = expLayoutsCoreContentFields::check( $class, array( 'colour' => array( 'Red', 'Green' ) ), false );
        $this->assertSame( array( 'invalid_field /fields/colour' ), self::codes( $r ) );
        $class['fields']['colour']['multiple'] = true;
        $r = expLayoutsCoreContentFields::check( $class, array( 'colour' => array( 'Red', 'Green' ) ), false );
        $this->assertSame( 'Red|Green', $r['values']['colour'] );
    }

    public function testDiff(): void
    {
        $class = self::article();
        $this->assertSame( array(), expLayoutsCoreContentFields::diff( array( 'title' => 'A' ), array( 'title' => 'A' ), $class ) );
        $this->assertSame( array( array( 'field' => 'title', 'from' => 'A', 'to' => 'B' ) ), expLayoutsCoreContentFields::diff( array( 'title' => 'A' ), array( 'title' => 'B' ), $class ) );
        $this->assertSame( array( array( 'field' => 'title', 'from' => null, 'to' => 'B' ) ), expLayoutsCoreContentFields::diff( null, array( 'title' => 'B' ), $class ) );
        $same = function ( $datatype, $a, $b ) { return $datatype === 'ezxmltext' && trim( $a ) === trim( $b ); };
        $this->assertSame( array(), expLayoutsCoreContentFields::diff( array( 'body' => '<x/> ' ), array( 'body' => '<x/>' ), $class, $same ) );
    }
}
