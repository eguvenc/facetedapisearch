<?php

namespace FacetedApiSearch;

use ApiBase;

class ApiFacetedSearch extends ApiBase {

    public function execute() {

        $params = $this->extractRequestParams();

        // INDEX belirleme
        $index = "wikibase_content_first";
        $esUrlBase = rtrim($this->getConfig()->get( 'ElasticsearchBaseUrl' ), '/');
        $esUrl = $esUrlBase ."/". $index . "/_search";

        $searchText = $params['query'] ?? '';
        $type = $params['type'] ?? '';

        $params['terms'] = json_decode($this->getRequest()->getVal('terms'), true) ?: [];
        $params['dates'] = json_decode($this->getRequest()->getVal('dates'), true) ?: [];
        $params['facets'] = json_decode($this->getRequest()->getVal('facets'), true) ?: [];
        $params['textFields'] = json_decode($this->getRequest()->getVal('textFields'), true) ?: ['wbfs_P1', 'wbfs_P2'];
        $params['ngramFields'] = json_decode($this->getRequest()->getVal('ngramFields'), true) ?: ['wbfs_P1.ngram', 'wbfs_P2.ngram'];

        // TERM filters (e.g. P5=Q2)
        $termFilters = [];
        if (!empty($params['terms'])) {
            foreach ($params['terms'] as $k => $v) {
                $termFilters[$k] = $v;
            }
        }

        // DATE filtreleri (e.g.. P3[gte]=2025-11-01)
        $dateFilters = [];
        if (!empty($params['dates'])) {
            foreach ($params['dates'] as $prop => $range) {
                $dateFilters[$prop] = $range; // gte / lte
            }
        }

        // FACET alanları
        $facetFields = $params['facets'] ?? [];

        // Pagination
        $page = intval($params['page'] ?? 1);
        $limit = intval($params['limit'] ?? 20);

        // Sorting
        $sortField = $params['sortField'] ?? null;
        $sortOrder = $params['sortOrder'] ?? 'asc';

        // Query builder
        $builder = new FacetQueryBuilder();
        $builder->setTextQuery(
            $searchText,
            $params['textFields'],
            $params['ngramFields']
        );
        /*
        $builder->setTextQuery(
                $searchText,
                ['wbfs_P1', 'wbfs_P2'],        // normal text
                ['wbfs_P1.ngram', 'wbfs_P2.ngram'] // ngram
            );
        */
        $builder->setTermFilters($termFilters);
        $builder->setDateFilters($dateFilters);
        $builder->setFacetAggregations($facetFields);
        $builder->setPagination($page, $limit);
        
        if ($sortField) {
            $builder->setSort($sortField, $sortOrder);
        }
        $esQuery = $builder->build();
        // print_r($esQuery);
        // die; 

        // Elasticsearch call
        $ch = curl_init($esUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($esQuery));
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response, true);

        // echo "<pre>".print_r($data, true)."</pre>";
        // die;

        $results = $data['hits']['hits'] ?? [];
        $hits = [];
        foreach ($results as $hit) {
            $hits[] = $hit['_source'];
        }

        $this->getResult()->addValue(null, $this->getModuleName(), [
            'hits' => $hits,
            'total' => $data['hits']['total']['value'] ?? 0,
            'aggregations' => $data['aggregations'] ?? [],
        ]);
    }
    
    public function getAllowedParams()
    {
        return [
            'type' => [
                'default' => 'Q2',
                'type' => 'string',
                'description' => 'Item type filter (e.g. Q2)'
            ],
            'query' => [
                'type' => 'string',
                'description' => 'Faceted search query string'
            ],
            'textFields' => [
                'type' => 'string',
                'description' => 'Normal text search fields as JSON array'
            ],
            'ngramFields' => [
                'type' => 'string',
                'description' => 'Ngram search fields as JSON array'
            ],
            'terms' => [
                'type' => 'string',
                'description' => 'Facet term filters (e.g. P5=Q2)',
            ],
            'dates' => [
                'type' => 'string',
            ],
            'facets' => [
                'type' => 'string',
                'description' => 'Facet fields as JSON array, we use for aggregations',
            ],
            'page' => [
                'type' => 'integer',
                'default' => 1,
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
