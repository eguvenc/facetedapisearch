
# Faceted Api Search

## LocalSettings.php

```php
# Development error & debug settings
$wgDevelopmentWarnings = true;
$wgShowExceptionDetails = true;
$wgShowDBErrorBacktrace = true;

# Elasticsearch configuration for FacetedApiSearch and WikibaseSearch
$wgElasticsearchIndexName = "wikibase_content_first";
$wgElasticsearchBaseUrl = "http://wbs-deploy-elasticsearch-1:9200";
```

Populate Suggestions for P Fields

```bash
php extensions/FacetedApiSearch/maintenance/UpdateSuggestIndex.php --index=wikibase_content_first
php maintenance/run.php extensions/FacetedApiSearch/maintenance/UpdateSuggestIndex.php --index=wikibase_content_first
```

```bash
php extensions/FacetedApiSearch/maintenance/RebuildSuggestIndex.php --index=wikibase_content_first
php maintenance/run.php extensions/FacetedApiSearch/maintenance/RebuildSuggestIndex.php --index=wikibase_content_first
```

Search API:

```bash
https://wikibase.everydayjazz.com/w/api.php?action=facetedsearch&query=Test1&terms={"P5":"Q2"}&dates={"P3":{"gte":"2025-11-01","lte":"2025-11-30"}}&facets=["P1","P2", "P3","P4","P5"]&textFields=["wbfs_P1","wbfs_P2","wbfs_Label"]&page=1&limit=20
```

Suggestion API:

```bash
https://wikibase.everydayjazz.com/w/api.php?action=facetedsearch&query=Te&suggest=1
```