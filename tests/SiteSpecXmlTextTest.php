<?php
/**
 * Rich text of the site spec: HTML to the internal XML of ezxmltext and back. No database.
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\TestCase;

class SiteSpecXmlTextTest extends TestCase
{
    protected $urls = array();

    protected function register()
    {
        $urls = &$this->urls;
        return function ( $url ) use ( &$urls ) {
            $id = array_search( $url, $urls, true );
            if ( $id === false )
            {
                $id = count( $urls ) + 1;
                $urls[$id] = $url;
            }
            return $id;
        };
    }

    protected function urlOf()
    {
        $urls = &$this->urls;
        return function ( $id ) use ( &$urls ) {
            return isset( $urls[$id] ) ? $urls[$id] : null;
        };
    }

    protected static function body( $xml )
    {
        // the XML without the declaration and the namespaces of the root
        $xml = preg_replace( '/^<\?xml[^>]*>\s*/', '', trim( $xml ) );
        return preg_replace( '/^<section[^>]*?(\/?)>/', '<section$1>', $xml );
    }

    public function testParagraphsAndInlineElements(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<p>Hello <strong>bold</strong> and <em>soft</em> <u>under</u></p><p>Two</p>', $this->register(), $warnings );
        $this->assertSame( '<section><paragraph>Hello <strong>bold</strong> and <emphasize>soft</emphasize> <custom name="underline">under</custom></paragraph><paragraph>Two</paragraph></section>', self::body( $xml ) );
        $this->assertSame( array(), $warnings );
        $this->assertStringStartsWith( '<?xml version="1.0" encoding="utf-8"?>', $xml );
        $this->assertStringContainsString( 'xmlns:custom="http://ez.no/namespaces/ezpublish3/custom/"', $xml );
    }

    public function testHeadersMakeSections(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<p>Intro</p><h2>One</h2><p>a</p><h3>One.one</h3><p>b</p><h2>Two</h2><p>c</p>', $this->register() );
        $this->assertSame( '<section><paragraph>Intro</paragraph><section><header>One</header><paragraph>a</paragraph><section><header>One.one</header><paragraph>b</paragraph></section></section><section><header>Two</header><paragraph>c</paragraph></section></section>', self::body( $xml ) );
        $this->assertSame( '<p>Intro</p><h2>One</h2><p>a</p><h3>One.one</h3><p>b</p><h2>Two</h2><p>c</p>', expLayoutsCoreSiteSpecXmlText::toHtml( $xml ) );
    }

    public function testASkippedHeaderLevelGetsAnEmptySection(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<h3>Deep</h3><p>x</p>', $this->register() );
        $this->assertSame( '<section><section><section><header>Deep</header><paragraph>x</paragraph></section></section></section>', self::body( $xml ) );
        $this->assertSame( '<h3>Deep</h3><p>x</p>', expLayoutsCoreSiteSpecXmlText::toHtml( $xml ) );
    }

    public function testLinksAreRegisteredAndReadBack(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<p><a href="https://example.org/a" target="_blank" title="Ex">out</a> <a href="#top">up</a> <a href="/about">about</a></p>', $this->register() );
        $this->assertSame( '<section><paragraph><link url_id="1" target="_blank" xhtml:title="Ex">out</link> <link anchor_name="top">up</link> <link url_id="2">about</link></paragraph></section>', self::body( $xml ) );
        $this->assertSame( '<p><a href="https://example.org/a" target="_blank" title="Ex">out</a> <a href="#top">up</a> <a href="/about">about</a></p>', expLayoutsCoreSiteSpecXmlText::toHtml( $xml, $this->urlOf() ) );
    }

    public function testUnsafeLinksAndScriptsAreRemoved(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<p onclick="x()">a <a href="javascript:alert(1)">b</a><script>evil()</script> <img src="x" onerror="y"></p>', $this->register(), $warnings );
        $this->assertSame( '<section><paragraph>a b</paragraph></section>', self::body( $xml ) );
        $this->assertContains( 'rich_text_cleaned', array_column( $warnings, 'code' ) );
        $this->assertSame( array(), $this->urls );
    }

    public function testWithoutALinkStoreLinksKeepTheirText(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '<p><a href="https://example.org">x</a></p>', null, $warnings );
        $this->assertSame( '<section><paragraph>x</paragraph></section>', self::body( $xml ) );
        $this->assertContains( 'link_not_kept', array_column( $warnings, 'code' ) );
    }

    public function testListsTablesQuotesLiteralsAndLines(): void
    {
        $html = '<ul><li>one</li><li><p>two</p><p>more</p></li></ul><ol><li>first</li></ol>'
              . '<table><tr><th>H</th><td colspan="2">C</td></tr></table>'
              . '<blockquote><p>Said</p></blockquote><pre>a &lt; b</pre><p>line 1<br>line 2</p>';
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( $html, $this->register() );
        $this->assertSame( '<section>'
            . '<paragraph><ul><li><paragraph>one</paragraph></li><li><paragraph>two</paragraph><paragraph>more</paragraph></li></ul></paragraph>'
            . '<paragraph><ol><li><paragraph>first</paragraph></li></ol></paragraph>'
            . '<paragraph><table class="" border="0" width="100%"><tr><th><paragraph>H</paragraph></th><td xhtml:colspan="2"><paragraph>C</paragraph></td></tr></table></paragraph>'
            . '<paragraph><custom name="quote"><paragraph>Said</paragraph></custom></paragraph>'
            . '<paragraph><literal>a &lt; b</literal></paragraph>'
            . '<paragraph><line>line 1</line><line>line 2</line></paragraph>'
            . '</section>', self::body( $xml ) );
        $back = expLayoutsCoreSiteSpecXmlText::toHtml( $xml );
        $this->assertSame( '<ul><li><p>one</p></li><li><p>two</p><p>more</p></li></ul><ol><li><p>first</p></li></ol>'
            . '<table><tr><th><p>H</p></th><td colspan="2"><p>C</p></td></tr></table>'
            . '<blockquote><p>Said</p></blockquote><pre>a &lt; b</pre><p>line 1<br>line 2</p>', $back );
    }

    public function testFromHtmlOfToHtmlGivesTheSameXml(): void
    {
        $html = '<h2>T</h2><p>a <strong>b</strong> <a href="https://x.example/">c</a></p><ul><li>d</li></ul><table><tr><td>e</td></tr></table><blockquote><p>f</p></blockquote><pre>g</pre><p>h<br>i</p>';
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( $html, $this->register() );
        $again = expLayoutsCoreSiteSpecXmlText::fromHtml( expLayoutsCoreSiteSpecXmlText::toHtml( $xml, $this->urlOf() ), $this->register() );
        $this->assertSame( $xml, $again );
        $this->assertTrue( expLayoutsCoreSiteSpecXmlText::same( $xml, $again ) );
    }

    public function testLooseTextIsAParagraphAndDivsAreUnwrapped(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( 'Just text <div><p>inside</p></div>', $this->register() );
        $this->assertSame( '<section><paragraph>Just text</paragraph><paragraph>inside</paragraph></section>', self::body( $xml ) );
    }

    public function testEmptyInput(): void
    {
        $xml = expLayoutsCoreSiteSpecXmlText::fromHtml( '', $this->register() );
        $this->assertSame( '<section/>', self::body( $xml ) );
        $this->assertSame( '', expLayoutsCoreSiteSpecXmlText::toHtml( $xml ) );
        $this->assertSame( '', expLayoutsCoreSiteSpecXmlText::toHtml( '' ) );
        $this->assertTrue( expLayoutsCoreSiteSpecXmlText::same( $xml, expLayoutsCoreSiteSpecXmlText::emptyXml() ) );
    }

    public function testStoredXmlOfTheEditorsReadsAsHtml(): void
    {
        $stored = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
                . '<section xmlns:image="http://ez.no/namespaces/ezpublish3/image/" xmlns:xhtml="http://ez.no/namespaces/ezpublish3/xhtml/" xmlns:custom="http://ez.no/namespaces/ezpublish3/custom/">'
                . '<section><header>Head</header><paragraph>See <link node_id="42">this</link> <link object_id="7">that</link><embed view="embed" size="medium" object_id="9"/></paragraph></section></section>';
        $html = expLayoutsCoreSiteSpecXmlText::toHtml( $stored, null, $warnings );
        $this->assertSame( '<h2>Head</h2><p>See <a href="/content/view/full/42">this</a> that</p>', $html );
        $codes = array_column( $warnings, 'code' );
        $this->assertContains( 'link_not_kept', $codes );
        $this->assertContains( 'rich_text_left_out', $codes );
    }

    public function testBrokenXmlIsLeftOut(): void
    {
        $this->assertSame( '', expLayoutsCoreSiteSpecXmlText::toHtml( '<section><paragraph>', null, $warnings ) );
        $this->assertSame( 'rich_text_unreadable', $warnings[0]['code'] );
    }

    public function testExternalEntitiesAreNotLoaded(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE section [<!ENTITY x SYSTEM "file:///etc/passwd">]><section><paragraph>&x;</paragraph></section>';
        $this->assertStringNotContainsString( 'root:', expLayoutsCoreSiteSpecXmlText::toHtml( $xml ) );
    }
}
