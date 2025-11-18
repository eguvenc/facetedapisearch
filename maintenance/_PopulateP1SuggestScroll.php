<?php
/**
 * Maintenance script: Populate wbfs_P1_suggest for all items in Elasticsearch using scroll API.
 *
 * Usage:
 * php maintenance/run.php extensions/FacetedApiSearch/maintenance/PopulateP1SuggestScroll.php --index=wikibase_content_first
 */

$IP = getenv('MW_INSTALL_PATH') ?: __DIR__ . '/../../..';
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\Maintenance\Maintenance;

/**
 * php maintenance/run.php extensions/FacetedApiSearch/maintenance/PopulateP1SuggestScroll.php --index=wikibase_content_first
 */
class PopulateP1SuggestScroll extends Maintenance {

    const SCROLL_SIZE = 500; // batch boyutu
    const SCROLL_TTL  = '1m'; // scroll context geçerlilik süresi

    public function __construct() {
        parent::__construct();
        $this->addOption(
            'index',
            'Name of the Elasticsearch index to populate suggest field',
            true
        );
    }

    public function execute(): void {
        $index = $this->getOption('index');
        $esBaseUrl = trim($this->getConfig()->get('ElasticsearchBaseUrl'), '/');

        $this->output("Starting to populate wbfs_P1_suggest for index '{$index}' using scroll...\n");

        // 1. İlk scroll request
        $query = [
            "_source" => ["wbfs_P1"],
            "query" => [
                "match_all" => (object)[]
            ],
            "size" => self::SCROLL_SIZE
        ];

        $url = "{$esBaseUrl}/{$index}/_search?scroll=" . self::SCROLL_TTL;

        $response = shell_exec(
            "curl -s -X GET '{$url}' -H 'Content-Type: application/json' -d '" . json_encode($query, JSON_UNESCAPED_SLASHES) . "'"
        );

        $data = json_decode($response, true);
        if (!$data || !isset($data['_scroll_id'])) {
            $this->error("Failed to initialize scroll. Raw response:\n$response");
            return;
        }

        $scrollId = $data['_scroll_id'];
        $hits = $data['hits']['hits'];
        $totalUpdated = 0;

        // 2. Scroll loop
        while (count($hits) > 0) {

            foreach ($hits as $doc) {
                $qid = $doc['_id'];
                $p1 = $doc['_source']['wbfs_P1'] ?? null;

                // Boş veya array değilse atla
                if (!$p1 || !is_array($p1) || count($p1) === 0) continue;

                // Array ise string yap
                $p1Str = implode(', ', $p1);

                $updatePayload = [
                    'doc' => [
                        'wbfs_P1_suggest' => ['input' => [$p1Str]]
                    ]
                ];

                shell_exec(
                    "curl -s -X POST '{$esBaseUrl}/{$index}/_update/{$qid}' -H 'Content-Type: application/json' -d '" . json_encode($updatePayload, JSON_UNESCAPED_SLASHES) . "'"
                );

                $totalUpdated++;
                if ($totalUpdated % 50 === 0) {
                    $this->output("Updated {$totalUpdated} documents so far...\n");
                }
            }

            // 3. Next scroll batch
            $scrollResponse = shell_exec(
                "curl -s -X GET '{$esBaseUrl}/_search/scroll' -H 'Content-Type: application/json' -d '" . json_encode([
                    "scroll" => self::SCROLL_TTL,
                    "scroll_id" => $scrollId
                ], JSON_UNESCAPED_SLASHES) . "'"
            );

            $scrollData = json_decode($scrollResponse, true);
            if (!$scrollData || !isset($scrollData['hits']['hits'])) break;

            $scrollId = $scrollData['_scroll_id'] ?? $scrollId;
            $hits = $scrollData['hits']['hits'];
        }

        $this->output("Done! Total documents updated: {$totalUpdated}\n");

        // 4. Optional: clear scroll
        shell_exec(
            "curl -s -X DELETE '{$esBaseUrl}/_search/scroll' -H 'Content-Type: application/json' -d '" . json_encode([
                "scroll_id" => [$scrollId]
            ]) . "'"
        );

        $this->output("Scroll context cleared.\n");
    }
}

$maintClass = PopulateP1SuggestScroll::class;
require_once RUN_MAINTENANCE_IF_MAIN;
