<?php
/**
 * Maintenance script: Populate wbfs_P1_suggest for all items in Elasticsearch.
 */

$IP = getenv('MW_INSTALL_PATH') ?: __DIR__ . '/../../..';
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\Maintenance\Maintenance;

/**
 * php extensions/FacetedApiSearch/maintenance/PopulateP1Suggest.php --index=wikibase_content_first
 */
class PopulateP1Suggest extends Maintenance {

    const SCROLL_SIZE = 500;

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

        $this->output("Starting to populate wbfs_P1_suggest for index '{$index}'...\n");

        $esBaseUrl = trim($this->getConfig()->get('ElasticsearchBaseUrl'), '/');

        // 1. Scroll ile tüm dokümanları çek
        $scrollSize = self::SCROLL_SIZE;
        $this->output("Fetching documents in batches of {$scrollSize}...\n");

        $response = shell_exec(
            "curl -s -X GET '{$esBaseUrl}/{$index}/_search?scroll=1m&size={$scrollSize}' -H 'Content-Type: application/json' -d '{\"_source\":[\"wbfs_P1\"],\"query\":{\"match_all\":{}}}'"
        );

        $data = json_decode($response, true);
        if (!$data || !isset($data['hits']['hits'])) {
            $this->error("Failed to fetch documents from Elasticsearch");
            return;
        }

        $total = count($data['hits']['hits']);
        $this->output("Fetched {$total} documents.\n");

        // 2. Her doküman için wbfs_P1_suggest alanını güncelle
        foreach ($data['hits']['hits'] as $doc) {
            $qid = $doc['_id'];
            $p1 = $doc['_source']['wbfs_P1'] ?? null;

            // Eğer array ise string yap
            if (is_array($p1)) {
                $p1 = implode(', ', $p1);
            }

            if (!$p1) continue;

            $this->output("Updating {$qid}: {$p1}\n");

            $updatePayload = [
                'doc' => [
                    'wbfs_P1_suggest' => [
                        'input' => [$p1]
                    ]
                ]
            ];

            shell_exec(
                "curl -s -X POST '{$esBaseUrl}/{$index}/_update/{$qid}' -H 'Content-Type: application/json' -d '" . json_encode($updatePayload) . "'"
            );
        }


        $this->output("All documents processed.\n");
    }
}

$maintClass = PopulateP1Suggest::class;
require_once RUN_MAINTENANCE_IF_MAIN;
