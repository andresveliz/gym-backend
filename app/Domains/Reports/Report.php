<?php

namespace App\Domains\Reports;

/**
 * Authorization anchor for the reports module. Reports are read-only
 * aggregations over other domains and have no own persisted entity;
 * this class exists so ReportPolicy can be resolved by the Gate.
 */
class Report {}
