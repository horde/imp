<?php

use PHPUnit\Framework\TestCase;

class Imp_Unit_Mime_Viewer_HtmlStyleTest extends TestCase
{
    public function testStyleDefaultsToCss(): void
    {
        $viewer = new class(new Horde_Mime_Part(), [
            'browser' => new Horde_Browser(),
            'charset' => 'UTF-8',
        ]) extends IMP_Mime_Viewer_Html {
            public function processStyles(DOMDocument $doc): void
            {
                $this->_tmp = ['base' => null, 'inline' => true];
                $this->_imptmp = ['style' => []];
                foreach (iterator_to_array($doc->getElementsByTagName('style')) as $style) {
                    $this->_node($doc, $style);
                }
                $this->_processDomDocument($doc);
            }
        };

        $doc = new DOMDocument();
        $doc->loadHTML('<html><head>'
            . '<style>.default { color: red; cursor: pointer; }</style>'
            . '<style type="text/css">.explicit { color: blue; }</style>'
            . '<style type="text/plain">.other { color: green; }</style>'
            . '</head><body></body></html>');
        $viewer->processStyles($doc);

        $styles = (new DOMXPath($doc))->query('//style[@type="text/css"]');
        $this->assertSame(1, $styles->length);
        $css = $styles->item(0)->textContent;
        $this->assertStringContainsString('.default', $css);
        $this->assertStringContainsString('.explicit', $css);
        $this->assertStringNotContainsString('.other', $css);
        $this->assertStringNotContainsString('cursor', $css);
    }
}
