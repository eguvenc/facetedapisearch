
# Faceted Api Search


## LocalSettings.php

```bash
# Development error & debug settings
$wgDevelopmentWarnings = true;
$wgShowExceptionDetails = true;
$wgShowDBErrorBacktrace = true;

# Elasticsearch configuration for FacetedApiSearch and WikibaseSearch
$wgElasticsearchIndexName = "wikibase_content_first";
$wgElasticsearchBaseUrl = "http://wbs-deploy-elasticsearch-1:9200";
```

## Backup current index

```bash
php extensions/FacetedApiSearch/maintenance/BackupAndReindexElastic.php --index=wikibase_content_first
```

## Current Version API Usage:

```bash
/w/api.php?action=facetedsearch&query=Test1&terms={"P5":"Q2"}&dates={"P3":{"gte":"2025-11-01","lte":"2025-11-30"}}&facets=["P1","P2", "P3","P4","P5"]&textFields=["wbfs_P1","wbfs_P2","wbfs_Label"]&page=1&limit=20
```

## NGram Next Version

```bash
/api.php?action=facetedsearch&query=Test1&terms={"P5":"Q2"}&dates={"P3":{"gte":"2025-11-01","lte":"2025-11-30"}}&facets=["P1","P3","P4","P5"]&textFields=["wbfs_P1","wbfs_P3","wbfs_Label"]&ngramFields=["wbfs_P1.ngram","wbfs_P3.ngram"]
```


