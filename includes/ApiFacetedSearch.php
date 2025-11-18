<?php

namespace FacetedApiSearch;

use ApiBase;

class ApiFacetedSearch extends ApiBase {

    public function execute() {
        $params = $this->extractRequestParams();
        if (!empty($params['suggest'])) {
            $this->executeSuggest($params);
        } else {
            $this->executeFacetSearch($params);
        }
    }
    
    private function executeFacetSearch($params) {
        $index = trim($this->getConfig()->get('ElasticsearchIndexName'));
        $esUrlBase = rtrim($this->getConfig()->get('ElasticsearchBaseUrl'), '/');
        $esUrl = $esUrlBase . "/" . $index . "/_search";

        $searchText = $params['query'] ?? '';
        $type = $params['type'] ?? '';

        $params['terms'] = json_decode($this->getRequest()->getVal('terms'), true) ?: [];
        $params['dates'] = json_decode($this->getRequest()->getVal('dates'), true) ?: [];
        $params['facets'] = json_decode($this->getRequest()->getVal('facets'), true) ?: [];
        $params['textFields'] = json_decode($this->getRequest()->getVal('textFields'), true) ?: ['wbfs_P1','wbfs_P2'];

        // TERM filters
        $termFilters = [];
        foreach ($params['terms'] as $k => $v) {
            $termFilters[$k] = $v;
        }

        // DATE filters
        $dateFilters = [];
        foreach ($params['dates'] as $prop => $range) {
            $dateFilters[$prop] = $range;
        }

        // FACET alanları
        $facetFields = $params['facets'] ?? [];

        // Pagination
        $page = intval($params['page'] ?? 1);
        $limit = intval($params['limit'] ?? 20);

        // Sorting
        $sortField = $params['sortField'] ?? null;
        $sortOrder = $params['sortOrder'] ?? 'asc';

        // Query builder (mevcut FacetQueryBuilder kullanılıyor)
        $builder = new FacetQueryBuilder();
        $builder->setTextQuery($searchText, $params['textFields']);
        $builder->setTermFilters($termFilters);
        $builder->setDateFilters($dateFilters);
        $builder->setFacetAggregations($facetFields, array_keys($dateFilters));
        $builder->setPagination($page, $limit);

        if ($sortField) {
            $builder->setSort($sortField, $sortOrder);
        }

        $esQuery = $builder->build();
        $data = $this->callElastic($esUrl, $esQuery);

        $hits = [];
        foreach ($data['hits']['hits'] ?? [] as $hit) {
            $hits[] = $hit['_source'];
        }

        $this->getResult()->addValue(null, $this->getModuleName(), [
            'hits' => $hits,
            'total' => $data['hits']['total']['value'] ?? 0,
            'aggregations' => $data['aggregations'] ?? [],
        ]);
    }

    private function executeSuggest($params) {
        $index = trim($this->getConfig()->get('ElasticsearchIndexName'));
        $esUrlBase = rtrim($this->getConfig()->get('ElasticsearchBaseUrl'), '/');
        $esUrl = $esUrlBase . "/" . $index . "/_search";

        $searchText = $params['query'] ?? '';
        if (!$searchText) {
            $this->getResult()->addValue(null, $this->getModuleName(), ['suggestions' => []]);
            return;
        }

        $esQuery = [
            'suggest' => [
                'p1-suggest' => [
                    'prefix' => $searchText,
                    'completion' => [
                        'field' => 'wbfs_P1_suggest',
                        'size' => 10
                    ]
                ]
            ]
        ];

        $data = $this->callElastic($esUrl, $esQuery);

        $suggestions = [];
        if (isset($data['suggest']['p1-suggest'][0]['options'])) {
            foreach ($data['suggest']['p1-suggest'][0]['options'] as $option) {
                $suggestions[] = $option['text'];
            }
        }

        $this->getResult()->addValue(null, $this->getModuleName(), ['suggestions' => $suggestions]);
    }

    private function callElastic($url, $query) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($query));
        $response = curl_exec($ch);
        curl_close($ch);
        return json_decode($response, true);
    }

    public function getAllowedParams() {
        return [
            'type' => [
                'type' => 'string',
                'default' => 'Q2'
            ],
            'query' => [
                'type' => 'string',
                'description' => 'Search query string / suggest prefix'
            ],
            'suggest' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'If true, run autocomplete suggestion'
            ],
            'textFields' => [
                'type' => 'string'
            ],
            'terms' => [
                'type' => 'string'
            ],
            'dates' => [
                'type' => 'string'
            ],
            'facets' => [
                'type' => 'string'
            ],
            'page' => [
                'type' => 'integer',
                'default' => 1
            ],
            'limit' => [
                'type' => 'integer',
                'default' => 20
            ],
            'sortField' => [
                'type' => 'string'
            ],
            'sortOrder' => [
                'type' => 'string',
                'default' => 'asc'
            ],
        ];
    }
}