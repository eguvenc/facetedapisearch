<?php
/**
 * Maintenance script: Backup old ES index, create ngram index, assign alias.
 */

$IP = getenv('MW_INSTALL_PATH') ?: __DIR__ . '/../../..';
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\Maintenance\Maintenance;

class BackupAndAliasNgram extends Maintenance {

    const SCROLL_SIZE = 1000;

    public function __construct() {
        parent::__construct();
        $this->addOption('index', 'Name of the Elasticsearch index to backup and reindex', true);
        $this->addOption('alias', 'Alias name to use as primary index', true);
    }

    public function execute(): void {
        $index = $this->getOption('index');        // eski index
        $alias = $this->getOption('alias');        // primary alias

        $timestamp = date('Ymd_His');
        $backupFile = "/tmp/{$index}_backup_{$timestamp}.json";
        $this->output("Step 1: Backup current index '{$index}' to '{$backupFile}'...\n");

        $esUrlBase = trim($this->getConfig()->get( 'ElasticsearchBaseUrl' ),'/');

        // Backup
        $scrollSize = self::SCROLL_SIZE;
        $backup = shell_exec("curl -s -X GET '{$esUrlBase}/{$index}/_search?scroll=1m&size={$scrollSize}' -H 'Content-Type: application/json' -d '{\"query\":{\"match_all\":{}}}'");
        if (!$backup) {
            $this->error("Failed to fetch data from Elasticsearch");
            return;
        }
        file_put_contents($backupFile, $backup);
        $this->output("Backup saved.\n");

        // Create ngram index
        $ngramIndex = $index . "_ngram";
        $this->output("Step 2: Create new ngram index '{$ngramIndex}' with keyword subfields...\n");

        $mapping = $this->getConfig()->get( 'FacetApiSearchMappings' );

        shell_exec("curl -s -X PUT '{$esUrlBase}/{$ngramIndex}' -H 'Content-Type: application/json' -d '" . json_encode($mapping) . "'");
        $this->output("New ngram index created.\n");

        // Reindex old data
        $this->output("Step 3: Reindex old data into '{$ngramIndex}'...\n");
        $reindexCmd = [
            'source' => ['index'=>$index],
            'dest'   => ['index'=>$ngramIndex]
        ];
        shell_exec("curl -s -X POST '{$esUrlBase}/_reindex?wait_for_completion=true&refresh' -H 'Content-Type: application/json' -d '" . json_encode($reindexCmd) . "'");
        $this->output("Reindex completed.\n");

        // Alias yönetimi
        $this->output("Step 4: Assign alias '{$alias}' to ngram index...\n");

        $aliasActions = [
            'actions' => [
                ['remove' => ['index' => '*', 'alias' => $alias]], // mevcut alias kaldır
                ['add'    => ['index' => $ngramIndex, 'alias' => $alias]] // ngram index’i alias olarak ekle
            ]
        ];
        shell_exec("curl -s -X POST '{$esUrlBase}/_aliases' -H 'Content-Type: application/json' -d '" . json_encode($aliasActions) . "'");
        $this->output("Alias '{$alias}' now points to '{$ngramIndex}'.\n");

        $this->output("All done. Backup: {$backupFile}, ngram index: {$ngramIndex}, alias: {$alias}\n");
    }
}

$maintClass = BackupAndAliasNgram::class;
require_once RUN_MAINTENANCE_IF_MAIN;
