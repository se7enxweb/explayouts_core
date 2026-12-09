<?php
/**
 * expLayoutsCoreSpecDiff: what a change would do to a layout. No database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SpecDiffTest extends TestCase
{
    private static function spec( array $zones, array $layout = array() ): array
    {
        return array( 'format' => 'exponential-layouts-spec', 'version' => 1,
                      'layout' => $layout + array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_1' ),
                      'zones' => $zones );
    }

    private static function title( string $text, string $name = '' ): array
    {
        return array( 'type' => 'title', 'name' => $name, 'view_type' => 'default', 'parameters' => array( 'title' => $text ) );
    }

    public function testSameSpecIsUnchanged(): void
    {
        $spec = self::spec( array( 'main' => array( 'link' => null, 'blocks' => array( self::title( 'A' ), self::title( 'B' ) ) ) ) );
        $diff = expLayoutsCoreSpecDiff::diff( $spec, $spec );
        $this->assertFalse( $diff['changed'] );
        $this->assertSame( array(), $diff['lines'] );
        $this->assertSame( 2, $diff['summary']['kept'] );
        $this->assertSame( 'unchanged', $diff['zones']['main']['status'] );
    }

    public function testObjectsAndArraysCompareEqual(): void
    {
        $spec = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ) ) ) ) );
        $asObject = json_decode( json_encode( $spec ) );
        $this->assertFalse( expLayoutsCoreSpecDiff::diff( $spec, $asObject )['changed'] );
    }

    public function testAddRemoveAndChange(): void
    {
        $before = self::spec( array( 'main' => array( 'blocks' => array(
            self::title( 'Keep' ), self::title( 'Old' ),
            array( 'type' => 'rich_text', 'parameters' => array( 'content' => '<p>x</p>' ) ) ) ) ) );
        $after = self::spec( array( 'main' => array( 'blocks' => array(
            self::title( 'Keep' ), self::title( 'New' ),
            array( 'type' => 'button', 'parameters' => array( 'text' => 'Go' ) ) ) ) ) );
        $diff = expLayoutsCoreSpecDiff::diff( $before, $after );
        $this->assertTrue( $diff['changed'] );
        $this->assertSame( array( 'added' => 1, 'removed' => 1, 'changed' => 1, 'kept' => 1, 'zones_changed' => 1 ), $diff['summary'] );
        $ops = array_column( $diff['zones']['main']['blocks'], 'op' );
        sort( $ops );
        $this->assertSame( array( 'add', 'change', 'keep', 'remove' ), $ops );
        foreach ( $diff['zones']['main']['blocks'] as $block )
            if ( $block['op'] === 'change' )
                $this->assertSame( array( array( 'field' => 'parameters.title', 'from' => 'Old', 'to' => 'New' ) ), $block['changes'] );
    }

    public function testInsertInTheMiddleKeepsTheRest(): void
    {
        $before = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ), self::title( 'C' ) ) ) ) );
        $after = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ), array( 'type' => 'button', 'parameters' => array() ), self::title( 'C' ) ) ) ) );
        $diff = expLayoutsCoreSpecDiff::diff( $before, $after );
        $this->assertSame( 2, $diff['summary']['kept'] );
        $this->assertSame( 1, $diff['summary']['added'] );
        $this->assertSame( 0, $diff['summary']['removed'] );
        $this->assertSame( array( 'main: + button at 1' ), $diff['lines'] );
    }

    public function testUnlistedZoneIsUntouchedInAPartialSpec(): void
    {
        $before = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ) ) ), 'side' => array( 'blocks' => array( self::title( 'S' ) ) ) ) );
        $after = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ) ) ) ) );
        $this->assertFalse( expLayoutsCoreSpecDiff::diff( $before, $after, true )['changed'] );
        $whole = expLayoutsCoreSpecDiff::diff( $before, $after, false );
        $this->assertTrue( $whole['changed'] );
        $this->assertSame( 'removed', $whole['zones']['side']['status'] );
        $this->assertSame( 1, $whole['summary']['removed'] );
    }

    public function testLinkAndLayoutFields(): void
    {
        $before = self::spec( array( 'header' => array( 'link' => null, 'blocks' => array() ) ) );
        $after = self::spec( array( 'header' => array( 'link' => array( 'layout' => 'header_footer', 'zone' => 'header' ), 'blocks' => array() ) ),
                             array( 'name' => 'Spring 2' ) );
        $diff = expLayoutsCoreSpecDiff::diff( $before, $after );
        $this->assertSame( array( array( 'field' => 'name', 'from' => 'Spring', 'to' => 'Spring 2' ) ), $diff['layout'] );
        $this->assertSame( array( 'layout' => 'header_footer', 'zone' => 'header' ), $diff['zones']['header']['link']['to'] );
        $this->assertContains( 'header: link (none) -> header_footer/header', $diff['lines'] );
    }

    public function testNewLayoutAddsEverything(): void
    {
        $after = self::spec( array( 'main' => array( 'blocks' => array( self::title( 'A' ), self::title( 'B' ) ) ) ) );
        $diff = expLayoutsCoreSpecDiff::diff( null, $after );
        $this->assertSame( 2, $diff['summary']['added'] );
        $this->assertSame( 'added', $diff['zones']['main']['status'] );
        $this->assertSame( 'identifier', $diff['layout'][0]['field'] );
    }

    public function testParameterKeyOrderDoesNotMatter(): void
    {
        $a = self::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'button', 'parameters' => array( 'text' => 'Go', 'link' => '/a' ) ) ) ) ) );
        $b = self::spec( array( 'main' => array( 'blocks' => array( array( 'type' => 'button', 'parameters' => array( 'link' => '/a', 'text' => 'Go' ) ) ) ) ) );
        $this->assertFalse( expLayoutsCoreSpecDiff::diff( $a, $b )['changed'] );
    }

    public function testPlaceholderChangeIsReportedAsCount(): void
    {
        $col = function ( array $left ) {
            return array( 'type' => 'two_columns', 'placeholders' => array( 'left' => $left, 'right' => array() ) );
        };
        $diff = expLayoutsCoreSpecDiff::diff( self::spec( array( 'main' => array( 'blocks' => array( $col( array() ) ) ) ) ),
                                              self::spec( array( 'main' => array( 'blocks' => array( $col( array( self::title( 'L' ) ) ) ) ) ) ) );
        $change = $diff['zones']['main']['blocks'][0];
        $this->assertSame( 'change', $change['op'] );
        $this->assertSame( array( array( 'field' => 'placeholders.left', 'from' => '0 block(s)', 'to' => '1 block(s)' ) ), $change['changes'] );
    }
}
