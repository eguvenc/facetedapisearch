<?php
/**
 * Maintenance script: Backup old ES index, create ngram index with keyword subfields, reindex.
 *
 * Usage:
 *  php maintenance/run.php extensions/FacetedApiSearch/maintenance/BackupAndReindexElastic.php --index=wikibase_content_first
 */

$IP = getenv('MW_INSTALL_PATH') ?: __DIR__ . '/../../..';
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\Maintenance\Maintenance;

class BackupAndReindexElastic extends Maintenance {

    const SCROLL_SIZE = 1000;

    public function __construct() {
        parent::__construct();
        $this->addOption('index', 'Name of the Elasticsearch index to backup and reindex', true);
    }

    public function execute(): void {
        $index = $this->getOption('index');
        $timestamp = date('Ymd_His');
        $backupFile = "/tmp/{$index}_backup_{$timestamp}.json";

        $this->output("Step 1: Backup current index '{$index}' to '{$backupFile}'...\n");

        $esUrlBase = trim($this->getConfig()->get( 'ElasticsearchBaseUrl' ),'/');

        $scrollSize = self::SCROLL_SIZE;
        $backup = shell_exec("curl -s -X GET '{$esUrlBase}/{$index}/_search?scroll=1m&size={$scrollSize}' -H 'Content-Type: application/json' -d '{\"query\":{\"match_all\":{}}}'");
        if (!$backup) {
            $this->error("Failed to fetch data from Elasticsearch");
            return;
        }
        file_put_contents($backupFile, $backup);
        $this->output("Backup saved.\n");

        $ngramIndex = $index . "_ngram";
        $this->output("Step 2: Create new ngram index '{$ngramIndex}' with keyword subfields...\n");

        $mapping = [
            "settings" => [
                "analysis" => [
                    "analyzer" => [
                        "ngram_analyzer" => [
                            "tokenizer" => "ngram_tokenizer",
                            "filter" => ["lowercase"]
                        ]
                    ],
                    "tokenizer" => [
                        "ngram_tokenizer" => [
                            "type" => "ngram",
                            "min_gram" => 2,
                            "max_gram" => 20,
                            "token_chars" => ["letter", "digit"]
                        ]
                    ]
                ]
            ],
            "mappings" => [
                "properties" => [
                    "wbfs_P1" => [
                        "type"=>"text",
                        "analyzer"=>"ngram_analyzer",
                        "search_analyzer"=>"standard",
                        "fields" => [
                            "keyword" => ["type"=>"keyword"]
                        ]
                    ],
                    "wbfs_P2" => [
                        "type"=>"text",
                        "analyzer"=>"ngram_analyzer",
                        "search_analyzer"=>"standard",
                        "fields" => [
                            "keyword" => ["type"=>"keyword"]
                        ]
                    ],
                    "wbfs_P3" => ["type"=>"date"],
                    "wbfs_P4" => ["type"=>"date"],
                    "wbfs_P5" => ["type"=>"keyword"] // artık aggregation çalışacak
                ]
            ]
        ];

        shell_exec("curl -s -X PUT '{$esUrlBase}/{$ngramIndex}' -H 'Content-Type: application/json' -d '" . json_encode($mapping) . "'");
        $this->output("New ngram index created.\n");

        $this->output("Step 3: Reindex old data into '{$ngramIndex}'...\n");
        $reindexCmd = [
            'source' => ['index'=>$index],
            'dest'   => ['index'=>$ngramIndex]
        ];
        shell_exec("curl -s -X POST '{$esUrlBase}/_reindex?wait_for_completion=true&refresh' -H 'Content-Type: application/json' -d '" . json_encode($reindexCmd) . "'");
        $this->output("Reindex completed.\n");

        $this->output("All done. Old index backup: {$backupFile}, new ngram index: {$ngramIndex}\n");
    }
}

$maintClass = BackupAndReindexElastic::class;
require_once RUN_MAINTENANCE_IF_MAIN;
