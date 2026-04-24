<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ExternalLinkSecurityTest extends TestCase
{
    public function test_target_blank_links_include_noopener_and_noreferrer(): void
    {
        $pageFiles = File::allFiles(resource_path('js/Pages'));
        $checkedAnchors = 0;

        foreach ($pageFiles as $file) {
            $content = File::get($file->getPathname());

            preg_match_all('/<a\b[^>]*target="_blank"[^>]*>/is', $content, $matches);

            foreach ($matches[0] as $anchor) {
                $checkedAnchors++;

                $hasNoopener = (bool) preg_match('/\brel="[^"]*\bnoopener\b[^"]*"/i', $anchor);
                $hasNoreferrer = (bool) preg_match('/\brel="[^"]*\bnoreferrer\b[^"]*"/i', $anchor);

                $this->assertTrue(
                    $hasNoopener && $hasNoreferrer,
                    sprintf('Missing rel="noopener noreferrer" in %s: %s', $file->getFilename(), trim($anchor))
                );
            }
        }

        $this->assertGreaterThan(0, $checkedAnchors, 'No target="_blank" links were found to validate.');
    }
}
