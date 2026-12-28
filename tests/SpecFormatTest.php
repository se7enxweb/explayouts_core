<?php
/**
 * The layout spec format: conversion from and to the transfer layout document, fingerprints, block keys, paths; the
 * JSON Schemas; the sanitizer. No database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SpecFormatTest extends TestCase
{
    public static function document(): array
    {
        return array(
            'id' => 31, 'identifier' => 'spring', 'name' => 'Spring', 'layout_type' => 'layout_2', 'shared' => false,
            'status' => 'draft', 'dependency' => false, 'created' => 1, 'modified' => 2,
            'zones' => array(
                array( 'identifier' => 'main', 'position' => 1, 'link' => null, 'blocks' => array(
                    array( 'definition_identifier' => 'list', 'name' => '', 'view_type' => 'grid', 'item_view_type' => 'card', 'position' => 1, 'placeholder' => '',
                           'parameters' => array( 'columns' => '3', 'old_style' => 'x' ), 'parameter_refs' => array(),
                           'collections' => array( array( 'collection_type' => 'manual', 'offset' => 0, 'limit' => 4, 'query' => null,
                               'items' => array( array( 'position' => 1, 'value_type' => 'ez_location', 'item_type' => 'manual', 'value_id' => 43, 'ref' => 'node:43' ),
                                                 array( 'position' => 0, 'value_type' => 'ez_content', 'item_type' => 'manual', 'value_id' => 7, 'ref' => 'object:7' ) ) ) ),
                           'children' => array() ),
                    array( 'definition_identifier' => 'title', 'name' => 'Intro', 'view_type' => 'default', 'item_view_type' => '', 'position' => 0, 'placeholder' => 'root',
                           'parameters' => array( 'title' => 'Spring' ), 'parameter_refs' => array(), 'collections' => array(),
                           'children' => array() ),
                    array( 'definition_identifier' => 'two_columns', 'name' => '', 'view_type' => 'two_columns_50_50', 'item_view_type' => '', 'position' => 2, 'placeholder' => '',
                           'parameters' => array(), 'parameter_refs' => array(), 'collections' => array(),
                           'children' => array(
                               array( 'definition_identifier' => 'title', 'name' => '', 'view_type' => 'default', 'item_view_type' => '', 'position' => 0, 'placeholder' => 'right',
                                      'parameters' => array( 'title' => 'R' ), 'parameter_refs' => array(), 'collections' => array(), 'children' => array() ),
                               array( 'definition_identifier' => 'title', 'name' => '', 'view_type' => 'default', 'item_view_type' => '', 'position' => 0, 'placeholder' => 'left',
                                      'parameters' => array( 'title' => 'L' ), 'parameter_refs' => array(), 'collections' => array(), 'children' => array() ),
                           ) ),
                    array( 'definition_identifier' => '', 'name' => '', 'view_type' => '', 'item_view_type' => '', 'position' => 9, 'placeholder' => '',
                           'parameters' => array(), 'parameter_refs' => array(), 'collections' => array(), 'children' => array() ),
                ) ),
                array( 'identifier' => 'header', 'position' => 0, 'link' => array( 'layout' => 'header_footer', 'zone' => 'header' ), 'blocks' => array() ),
                array( 'identifier' => 'footer', 'position' => 2, 'link' => null, 'blocks' => array() ),
            ),
        );
    }

    public function testFromDocument(): void
    {
        $spec = expLayoutsCoreSpecFormat::fromDocument( self::document(), array( 'list' => array( 'columns' ), 'title' => array( 'title' ), 'two_columns' => array() ) );
        $this->assertSame( 'exponential-layouts-spec', $spec['format'] );
        $this->assertSame( 1, $spec['version'] );
        $this->assertSame( array( 'identifier' => 'spring', 'name' => 'Spring', 'type' => 'layout_2', 'shared' => false ), $spec['layout'] );
        $this->assertSame( array( 'header', 'main', 'footer' ), array_keys( $spec['zones'] ), 'zones in their order' );
        $this->assertSame( array( 'layout' => 'header_footer', 'zone' => 'header' ), $spec['zones']['header']['link'] );
        $main = $spec['zones']['main']['blocks'];
        $this->assertCount( 3, $main, 'the zone root artefact without a definition is left out' );
        $this->assertSame( 'title', $main[0]['type'], 'blocks by position' );
        $this->assertSame( array( 'columns' => '3' ), $main[1]['parameters'] );
        $this->assertSame( array( 'old_style' => 'x' ), $main[1]['legacy_parameters'], 'a parameter the definition does not declare' );
        $this->assertSame( array( 'type' => 'manual', 'offset' => 0, 'limit' => 4, 'items' => array( array( 'object' => 7 ), array( 'node' => 43 ) ) ), $main[1]['collection'] );
        $this->assertSame( array( 'right', 'left' ), array_keys( $main[2]['placeholders'] ) );
        $this->assertSame( 'L', $main[2]['placeholders']['left'][0]['parameters']['title'] );
    }

    public function testRoundTripKeepsTheFingerprint(): void
    {
        $document = self::document();
        // the artefact block holds nothing and is not written again
        array_pop( $document['zones'][0]['blocks'] );
        $spec = expLayoutsCoreSpecFormat::fromDocument( $document, array( 'list' => array( 'columns' ), 'title' => array( 'title' ), 'two_columns' => array() ) );
        $zones = array();
        $position = 0;
        foreach ( $spec['zones'] as $identifier => $zone )
            $zones[] = expLayoutsCoreSpecFormat::zoneToDocument( $identifier, $zone, $position++ );
        $rebuilt = array( 'identifier' => 'spring', 'name' => 'Spring', 'layout_type' => 'layout_2', 'shared' => false, 'zones' => $zones );

        // positions differ (zones renumbered, the "root" placeholder of a top-level block): the canonical form keeps the content
        $a = expLayoutsCoreSpecFormat::canonical( $document );
        $b = expLayoutsCoreSpecFormat::canonical( $rebuilt );
        foreach ( array( 'header', 'main', 'footer' ) as $zone )
        {
            $this->assertSame( $a['zones'][$zone]['link'], $b['zones'][$zone]['link'] );
            $this->assertSame( $a['zones'][$zone]['blocks'], $b['zones'][$zone]['blocks'], $zone );
        }
    }

    public function testFingerprintIgnoresIdsAndTimes(): void
    {
        $a = self::document();
        $b = $a;
        $b['id'] = 99;
        $b['modified'] = 12345;
        $b['status'] = 'published';
        $b['zones'][0]['blocks'][0]['collections'][0]['items'][0]['ref'] = 'node:999';
        $this->assertSame( expLayoutsCoreSpecFormat::fingerprint( $a ), expLayoutsCoreSpecFormat::fingerprint( $b ) );
        $b['zones'][0]['blocks'][1]['parameters']['title'] = 'Summer';
        $this->assertNotSame( expLayoutsCoreSpecFormat::fingerprint( $a ), expLayoutsCoreSpecFormat::fingerprint( $b ) );
        $this->assertSame( '', expLayoutsCoreSpecFormat::fingerprint( null ) );
        $this->assertSame( 64, strlen( expLayoutsCoreSpecFormat::fingerprint( $a ) ) );
    }

    public function testBlockKeyAndExisting(): void
    {
        $a = array( 'type' => 'title', 'parameters' => array( 'title' => 'x', 'use_link' => true ) );
        $b = array( 'parameters' => array( 'use_link' => '1', 'title' => 'x' ), 'type' => 'title' );
        $this->assertSame( expLayoutsCoreSpecFormat::blockKey( $a ), expLayoutsCoreSpecFormat::blockKey( $b ), 'the stored text of a value is what counts' );
        $c = array( 'type' => 'title', 'parameters' => array( 'title' => 'y' ) );
        $this->assertNotSame( expLayoutsCoreSpecFormat::blockKey( $a ), expLayoutsCoreSpecFormat::blockKey( $c ) );

        $existing = expLayoutsCoreSpecFormat::existing( SpecCatalogFixture::spec( array( 'main' => array( 'blocks' => array(
            array( 'type' => 'two_columns', 'placeholders' => array( 'left' => array( $c ) ) ) ) ) ) ) );
        $this->assertCount( 2, $existing['blocks'], 'blocks at every depth' );
        $this->assertArrayHasKey( expLayoutsCoreSpecFormat::valueKey( 'title', 'title', 'y' ), $existing['values'] );
    }

    public function testPaths(): void
    {
        $this->assertSame( array( 'main', array( 2 ) ), expLayoutsCoreSpecFormat::parsePath( 'main/2' ) );
        $this->assertSame( array( 'main', array( 0, 'left', 1 ) ), expLayoutsCoreSpecFormat::parsePath( '/main/0/left/1/' ) );
        foreach ( array( 'main', 'main/x', 'main/0/left', '../main/0', 'main/-1', 'ma in/0', '' ) as $bad )
            $this->assertNull( expLayoutsCoreSpecFormat::parsePath( $bad ), $bad );

        $zones = array( 'main' => array( 'blocks' => array(
            array( 'type' => 'title' ),
            array( 'type' => 'two_columns', 'placeholders' => array( 'left' => array( array( 'type' => 'list' ) ) ) ),
        ) ) );
        $location = expLayoutsCoreSpecFormat::locate( $zones, 'main/1/left/0', false, $error );
        $this->assertSame( 'list', $location[0][$location[1]]['type'] );
        $location[0][$location[1]]['type'] = 'grid';
        $this->assertSame( 'grid', $zones['main']['blocks'][1]['placeholders']['left'][0]['type'], 'the location is a reference into the zones' );

        $this->assertNull( expLayoutsCoreSpecFormat::locate( $zones, 'main/2', false, $error ) );
        $this->assertNotNull( expLayoutsCoreSpecFormat::locate( $zones, 'main/2', true, $error ), 'appending' );
        $this->assertNull( expLayoutsCoreSpecFormat::locate( $zones, 'side/0', true, $error ) );
        $this->assertStringContainsString( 'no zone', $error );
        $this->assertNull( expLayoutsCoreSpecFormat::locate( $zones, 'main/5/left/0', true, $error ) );
    }

    public function testDecode(): void
    {
        $this->assertSame( array( 'a' => 1 ), expLayoutsCoreSpecFormat::decode( '{"a":1}' ) );
        $this->assertNull( expLayoutsCoreSpecFormat::decode( '{"a":', $error ) );
        $this->assertStringContainsString( 'not valid JSON', $error );
        $this->assertNull( expLayoutsCoreSpecFormat::decode( 5, $error ) );
        $deep = str_repeat( '[', 100 ) . str_repeat( ']', 100 );
        $this->assertNull( expLayoutsCoreSpecFormat::decode( $deep, $error ), 'nesting is limited' );
    }

    public function testDocumentSchemaFileMatchesTheCode(): void
    {
        $file = dirname( __DIR__ ) . '/share/spec/layout-spec-1.schema.json';
        $this->assertFileExists( $file );
        $this->assertSame( json_decode( json_encode( expLayoutsCoreSpecSchema::document() ), true ), json_decode( file_get_contents( $file ), true ),
            'share/spec/layout-spec-1.schema.json is expLayoutsCoreSpecSchema::document() (regenerate the file after a change)' );
    }

    public function testExampleSpecsValidate(): void
    {
        foreach ( glob( dirname( __DIR__ ) . '/share/spec/examples/*.json' ) as $file )
        {
            $spec = json_decode( file_get_contents( $file ), true );
            $this->assertIsArray( $spec, basename( $file ) );
            $this->assertSame( 'exponential-layouts-spec', $spec['format'], basename( $file ) );
        }
    }

    public function testParameterSchemas(): void
    {
        $schema = expLayoutsCoreSpecSchema::parameterSchema( array( 'name' => 'Level', 'type' => 'integer', 'default' => 2, 'min' => 1, 'max' => 6 ) );
        $this->assertSame( 'Level', $schema['title'] );
        $this->assertSame( array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 6 ), $schema['anyOf'][0] );
        $this->assertSame( '2', $schema['default'] );
        $schema = expLayoutsCoreSpecSchema::parameterSchema( array( 'type' => 'select', 'options' => array( '' => 'None', 'a' => 'A' ) ) );
        $this->assertSame( array( '', 'a' ), $schema['enum'] );
        $schema = expLayoutsCoreSpecSchema::parameterSchema( array( 'type' => 'multiselect', 'options' => array( 'x' => 'X' ) ) );
        $this->assertSame( 'array', $schema['type'] );
        $schema = expLayoutsCoreSpecSchema::parameterSchema( array( 'type' => 'compound_checkbox' ), array( 'x-group' => 'design' ) );
        $this->assertSame( 'boolean', $schema['anyOf'][0]['type'] );
        $this->assertSame( 'design', $schema['x-group'] );

        $flat = expLayoutsCoreSpecSchema::flatten( array( 'use_link' => array( 'type' => 'compound_checkbox', 'children' => array(
            'link' => array( 'type' => 'string' ), 'link:deep' => array( 'type' => 'compound_checkbox', 'children' => array( 'link:deeper' => array( 'type' => 'string' ) ) ) ) ) ) );
        $this->assertSame( array( 'use_link', 'link', 'link:deep', 'link:deeper' ), array_keys( $flat ) );
        $this->assertSame( 'link:deep', $flat['link:deeper']['x-parent'] );

        $block = SpecCatalogFixture::catalog()['blocks']['two_columns']['schema'];
        $this->assertSame( array( 'left', 'right' ), array_keys( $block['properties']['placeholders']['properties'] ) );
        $this->assertFalse( $block['additionalProperties'] );
    }

    public function testSanitizer(): void
    {
        list( $html, $removed ) = expLayoutsCoreSpecSanitizer::richText( '<h2>T</h2><p>a <em>b</em> <a href="https://x.example" target="_blank">c</a></p><ul><li>d</li></ul>' );
        $this->assertSame( 0, $removed );
        $this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
        list( $html, $removed ) = expLayoutsCoreSpecSanitizer::richText( '<p style="color:red" class="x">a<iframe src="https://x"></iframe><svg onload="x"><script>1</script></svg><!-- c --><custom>kept text</custom></p>' );
        $this->assertSame( '<p>akept text</p>', $html );
        $this->assertGreaterThanOrEqual( 5, $removed );
        list( $html, ) = expLayoutsCoreSpecSanitizer::richText( 'Ünïcödé &amp; <b>bold</b>' );
        $this->assertSame( 'Ünïcödé &amp; <b>bold</b>', $html );
        $this->assertSame( array( '', 0 ), expLayoutsCoreSpecSanitizer::richText( '' ) );

        $this->assertNull( expLayoutsCoreSpecSanitizer::plainTextProblem( 'a < b & c > d' ) );
        $this->assertNotNull( expLayoutsCoreSpecSanitizer::plainTextProblem( '<b>' ) );
        $this->assertNotNull( expLayoutsCoreSpecSanitizer::plainTextProblem( "\x00" ) );
        $this->assertNotNull( expLayoutsCoreSpecSanitizer::plainTextProblem( "\xC3\x28" ) );
        $this->assertNull( expLayoutsCoreSpecSanitizer::urlProblem( '' ) );
        $this->assertNotNull( expLayoutsCoreSpecSanitizer::urlProblem( 'https://a.example/ b' ) );
        $this->assertNotNull( expLayoutsCoreSpecSanitizer::urlProblem( " javascript:x" ) );
    }

    public function testDisplaySettingsSurviveBothWaysAndCountInTheFingerprint(): void
    {
        $names = array( 'list' => array( 'columns' ), 'title' => array( 'title' ), 'two_columns' => array() );
        $plain = expLayoutsCoreSpecFormat::fromDocument( self::document(), $names );
        $this->assertStringNotContainsString( '"display"', json_encode( $plain ), 'nothing is added to a layout without settings' );

        $document = self::document();
        $config = array( 'visibility' => array( 'visibility_status' => 'hidden' ) );
        $document['zones'][0]['blocks'][0] += array( 'config' => $config, 'translatable' => false );
        $document['zones'][0]['blocks'][0]['collections'][0]['items'][1] += array( 'view_type' => 'overlay' );
        $spec = expLayoutsCoreSpecFormat::fromDocument( $document, $names );
        $list = $spec['zones']['main']['blocks'][1];
        $this->assertSame( array( 'config' => $config, 'translatable' => false ), $list['display'] );
        $this->assertSame( array( array( 'object' => 7, 'view_type' => 'overlay' ), array( 'node' => 43 ) ), $list['collection']['items'] );

        $back = expLayoutsCoreSpecFormat::zoneToDocument( 'main', $spec['zones']['main'], 1 );
        $block = $back['blocks'][1];
        $this->assertSame( $config, $block['config'] );
        $this->assertFalse( $block['translatable'] );
        $this->assertSame( 'overlay', $block['collections'][0]['items'][0]['view_type'] );
        $this->assertNotSame( expLayoutsCoreSpecFormat::fingerprint( $document ), expLayoutsCoreSpecFormat::fingerprint( self::document() ) );
    }
}
