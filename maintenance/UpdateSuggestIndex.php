<?php
/**
 * Maintenance script: Bulk update suggest fields from job queue
 *
 * Usage:
 * php maintenance/run.php extensions/FacetedApiSearch/maintenance/UpdateSuggestIndex.php --index=wikibase_content_first
 */

$IP = getenv('MW_INSTALL_PATH') ?: __DIR__ . '/../../..';
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\Maintenance\Maintenance;
use MediaWiki\MediaWikiServices;

/**
 * php maintenance/run.php extensions/FacetedApiSearch/maintenance/UpdateSuggestIndex.php --index=wikibase_content_first
 */
class UpdateSuggestIndex extends Maintenance {
    public function __construct() {
        parent::__construct();
        $this->addOption('index', 'Elasticsearch index name', true);
    }

    public function execute(): void {
        global $wgFacetedSuggestProperties;

        if (empty($wgFacetedSuggestProperties) || !is_array($wgFacetedSuggestProperties)) {
            $this->fatalError(
                "ERROR: \$wgFacetedSuggestProperties not defined in LocalSettings.php\n" .
                "Example:\n\$wgFacetedSuggestProperties = ['P1','P2','P3'];\n"
            );
        }

        $index = $this->getOption('index');

        // Elasticsearch URL
        $config = MediaWikiServices::getInstance()->getConfigFactory()->makeConfig('CirrusSearch');
        // $clusters = $config->get('CirrusSearchClusters');
        // $clusterName = array_key_first($clusters);
        // $esBaseUrl = $clusters[$clusterName][0];
        $esBaseUrl = rtrim($this->getConfig()->get('ElasticsearchBaseUrl'), '/');

        $this->output("Elasticsearch: $esBaseUrl\n");
        $this->output("Suggest Properties: " . implode(', ', $wgFacetedSuggestProperties) . "\n\n");

        $group = MediaWikiServices::getInstance()->getJobQueueGroup();
        $itemIds = [];

        foreach ($group->getQueueTypes() as $type) {
            $queue = $group->get($type);
            foreach ($queue->getAllQueuedJobs() as $job) {
                $params = $job->getParams();
                if (!empty($params['title']) && str_starts_with($params['title'], 'Q')) {
                    $itemIds[] = $params['title'];
                }
            }
        }

        $itemIds = array_unique($itemIds);

        if (empty($itemIds)) {
            $this->output("No changed items in job queue.\n");
            return;
        }

        $this->output("Found " . count($itemIds) . " changed items.\n\n");

        $bulk = "";
        $batchSize = 0;
        $updatedDocs = 0;

        foreach ($itemIds as $qid) {
            // Elasticsearch sorgusu artık title.keyword ile
            $query = [
                "_source" => true,
                "query" => [
                    "term" => ["title.keyword" => $qid]
                ]
            ];

            $cmd = "curl -s -X GET '$esBaseUrl/$index/_search' " .
                "-H 'Content-Type: application/json' -d '" .
                json_encode($query, JSON_UNESCAPED_SLASHES) . "'";
            $res = shell_exec($cmd);

            $json = json_decode($res, true);

            if (empty($json['hits']['hits'][0])) {
                $this->output("Skip: $qid not found\n");
                continue;
            }

            $hit = $json['hits']['hits'][0];
            $docId = $hit['_id'];
            $source = $hit['_source'];

            $suggestData = [];
            foreach ($wgFacetedSuggestProperties as $prop) {
                $field = "wbfs_$prop";
                if (!isset($source[$field]) || empty($source[$field])) continue;

                $value = (array)$source[$field];
                $value = array_filter(array_map('strval', $value), fn($v) => trim($v) !== "");
                if (!$value) continue;

                $suggestData["{$field}_suggest"] = ["input" => array_values($value)];
            }

            if (!$suggestData) continue;

            // Bulk update
            $bulk .= json_encode(["update" => ["_index" => $index, "_id" => $docId]]) . "\n";
            $bulk .= json_encode(["doc" => $suggestData]) . "\n";

            $batchSize++;
            $updatedDocs++;

            if ($batchSize >= 200) {
                $this->sendBulk($esBaseUrl, $bulk);
                $bulk = "";
                $batchSize = 0;
            }
        }

        if ($batchSize > 0) $this->sendBulk($esBaseUrl, $bulk);

        $this->output("\nBulk update completed. Updated: $updatedDocs documents.\n");
    }

    private function sendBulk(string $esBaseUrl, string $payload): void {
        $tmp = tempnam(sys_get_temp_dir(), 'esbulk');
        file_put_contents($tmp, $payload);

        shell_exec(
            "curl -s -X POST '$esBaseUrl/_bulk' -H 'Content-Type: application/x-ndjson' --data-binary '@$tmp'"
        );

        unlink($tmp);
    }
}

$maintClass = UpdateSuggestIndex::class;
require_once RUN_MAINTENANCE_IF_MAIN;
