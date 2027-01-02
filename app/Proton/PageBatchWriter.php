<?php

declare(strict_types=1);

namespace App\Proton;

use Twig\Environment;

// ---------------------------------------------------------------------------------
// Proton Distributor
// ---------------------------------------------------------------------------------
class PageBatchWriter extends PageWriter
{
    protected string $batchkey;

    public function __construct(Page $page, Environment $twig, Config $config)
    {
        $this->config = $config;
        $this->page   = $page;
        $this->twig   = $twig;
    }

    /** @var string[] Fields computed by Page::computeMetadata that must be rebuilt per batch item */
    private const array COMPUTED_FIELDS = [
        'url', 'canonical', 'title', 'filename', 'dirname', 'ext',
        'path', 'outputPath', 'depth', 'isIndex', 'parent', 'slug',
    ];

    public function processBatch(): void
    {
        $batchkey  = Page::text($this->page->getPageData(Page::BATCHKEY), Page::BATCHKEY);
        $batchData = $this->page->getData($batchkey);
        foreach ($batchData as $key => $props) {
            $this->batchkey = (string)$key;

            // merge batch data into the global data batch key
            $data          = $this->page->data;
            $data['batch'] = $props;

            // Strip all computed fields so they get rebuilt for this batch key
            $frontmatter = $data['page'];
            foreach (self::COMPUTED_FIELDS as $field) {
                unset($frontmatter[$field]);
            }

            // Recompute metadata using batch key as the filename
            $computed = Page::computeMetadata(
                $this->page->name,
                $this->batchkey,
                $this->page->dirname,
                $this->page->ext,
                $frontmatter,
                $this->config,
            );

            // Merge: computed values first, then frontmatter overrides
            $data['page'] = array_merge($computed, $frontmatter);

            $this->output = $this->render($data);
            $this->path   = $this->buildPagePath();
            $this->formatOutput();
            $this->addLiveReload();
            $this->savePage();
        }
    }

    #[\Override]
    protected function buildPagePath(): string
    {
        $filePath = [];

        // Directory
        if ($this->page->dirname) {
            $filePath[] = $this->page->dirname;
        }

        // Filename
        $filePath[] = $this->batchkey;

        // Auto Index (skip if batch key is already "index")
        if (Page::usesIndexFolder($this->batchkey, $this->page->ext, $this->config)) {
            $filePath[] = 'index';
        }

        // Extension
        $ext = $this->findExtension();

        return implode(DIRECTORY_SEPARATOR, $filePath) . ".$ext";
    }
}
