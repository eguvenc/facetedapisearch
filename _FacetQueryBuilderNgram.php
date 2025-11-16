<?php

namespace FacetedApiSearch;

class FacetQueryBuilder {

    private array $filter = [];
    private array $aggregations = [];

    private int $page = 1;
    private int $pageSize = 20;

    private ?array $sort = null;

    /**
     * TEXT QUERY → Inside should, then inside must as a bool
     */
    public function setTextQuery(string $text, array $fields, array $ngramFields): self {
        if ($text !== '') {
            $should = [];
            foreach ($fields as $f) {
                $should[] = ["match" => [$f => $text]];
            }
            foreach ($ngramFields as $f) {
                $should[] = ["match" => [$f => $text]];
            }

            if (!empty($should)) {
                $this->must[] = [
                    "bool" => [
                        "should" => $should,
                        "minimum_should_match" => 1
                    ]
                ];
            }
        }
        return $this;
    }

    /**
     * TERM FILTERS (P5=Q2 → filter context)
     */
    public function setTermFilters(array $filters): self {
        foreach ($filters as $prop => $value) {
            $esField = "wbfs_" . $prop . ".keyword";

            $this->filter[] = [
                "term" => [
                    $esField => $value
                ]
            ];
        }
        return $this;
    }

    /**
     * DATE FILTERS (range → filter context)
     */
    public function setDateFilters(array $filters): self {
        foreach ($filters as $prop => $range) {
            $esField = "wbfs_" . $prop;
            $rangeQuery = [];
            foreach (['gte', 'lte'] as $key) {
                if (isset($range[$key])) {
                    $rangeQuery[$key] = $range[$key];
                }
            }
            if (!empty($rangeQuery)) {
                $this->filter[] = [
                    "range" => [
                        $esField => $rangeQuery
                    ]
                ];
            }
        }
        return $this;
    }

    /**
     * FACETS
     */
    public function setFacetAggregations(array $fields): self {
        foreach ($fields as $prop) {
            $esField = "wbfs_" . $prop . ".keyword";

            $this->aggregations["facet_" . $prop] = [
                "terms" => [
                    "field" => $esField,
                    "size"  => 50
                ]
            ];
        }
        return $this;
    }

    /**
     * PAGINATION
     */
    public function setPagination(int $page, int $pageSize): self {
        $this->page = max(1, $page);
        $this->pageSize = max(1, $pageSize);
        return $this;
    }

    /**
     * SORTING
     */
    public function setSort(string $field, string $order = "asc"): self {
        $this->sort = [
            [
                $field => [
                    "order" => $order
                ]
            ]
        ];
        return $this;
    }

    /**
     * BUILD FINAL QUERY
     */
    public function build(): array {

        $bool = [];

        if (!empty($this->filter)) {
            $bool["filter"] = $this->filter;
        }

        $result = [
            "from" => ($this->page - 1) * $this->pageSize,
            "size" => $this->pageSize,
            "query" => [
                "bool" => $bool
            ],
        ];

        if (!empty($this->aggregations)) {
            $result["aggs"] = $this->aggregations;
        }

        if ($this->sort !== null) {
            $result["sort"] = $this->sort;
        }

        return $result;
    }
}
