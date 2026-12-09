<?php
/**
 * The JSON Schema of the site spec says what the validator checks: the same format, version, patterns and setting
 * keys. The example site is a site spec. No database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SiteSpecSchemaTest extends TestCase
{
    protected static function schema()
    {
        $schema = json_decode( file_get_contents( dirname( __DIR__ ) . '/share/spec/site-spec-1.schema.json' ), true );
        return $schema;
    }

    protected static function pattern( $php )
    {
        return substr( $php, 1, -1 );
    }

    public function testFormatAndVersion(): void
    {
        $schema = self::schema();
        $this->assertIsArray( $schema );
        $this->assertSame( expLayoutsCoreSiteSpecFormat::FORMAT, $schema['properties']['format']['const'] );
        $this->assertSame( expLayoutsCoreSiteSpecFormat::VERSION, $schema['properties']['version']['const'] );
    }

    public function testPatternsAreTheValidatorsPatterns(): void
    {
        $schema = self::schema();
        $this->assertSame( self::pattern( expLayoutsCoreSiteSpecFormat::SITE_PATTERN ), $schema['properties']['site']['properties']['identifier']['pattern'] );
        $this->assertSame( self::pattern( expLayoutsCoreSiteSpecFormat::ITEM_PATTERN ), $schema['$defs']['itemId']['pattern'] );
        $this->assertSame( self::pattern( expLayoutsCoreSiteSpecFormat::REMOTE_ID_PATTERN ), $schema['$defs']['remoteId']['pattern'] );
        $this->assertSame( self::pattern( expLayoutsCoreSpecFormat::IDENTIFIER_PATTERN ), $schema['properties']['layouts']['items']['properties']['layout']['properties']['identifier']['pattern'] );
    }

    public function testSettingsAndLimits(): void
    {
        $schema = self::schema();
        $this->assertSame( array_keys( expLayoutsCoreSiteSpecValidator::$settings ), array_keys( $schema['properties']['settings']['properties'] ) );
        $this->assertSame( expLayoutsCoreSiteSpecValidator::$defaultLimits['max_layouts'], $schema['properties']['layouts']['maxItems'] );
        $this->assertSame( expLayoutsCoreSiteSpecValidator::$defaultLimits['max_rules'], $schema['properties']['rules']['maxItems'] );
    }

    public function testTheExampleSiteIsASiteSpec(): void
    {
        $spec = json_decode( file_get_contents( dirname( __DIR__ ) . '/share/spec/site-examples/community-garden.json' ), true );
        $this->assertIsArray( $spec );
        $this->assertSame( 'exponential-site-spec', $spec['format'] );
        // its references name items it holds
        $ids = array();
        $walk = function ( array $items ) use ( &$walk, &$ids ) {
            foreach ( $items as $item )
            {
                $ids[] = $item['id'];
                if ( isset( $item['children'] ) )
                    $walk( $item['children'] );
            }
        };
        $walk( $spec['content']['items'] );
        preg_match_all( '/"@([A-Za-z0-9_\-]+)"/', json_encode( $spec ), $matches );
        $this->assertNotEmpty( $matches[1] );
        foreach ( $matches[1] as $reference )
            $this->assertContains( $reference, $ids );
    }
}
