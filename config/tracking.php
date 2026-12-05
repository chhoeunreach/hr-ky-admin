<?php

/*
 * Live GPS tracking for Go Out (branch route) and Delivery.
 *
 * "client" profiles are returned to the mobile app as `tracking_config` so it can
 * balance accuracy against battery/data: record on movement (distance filter),
 * slow down while stationary, and upload points in batches.
 *
 * "filter" is applied on the server to every incoming point so GPS jitter, bad fixes
 * and duplicates never reach the map, whatever the phone sends.
 */
return [
    'client' => [
        'go_out' => [
            'accuracy' => env('TRACKING_GO_OUT_ACCURACY', 'high'),          // high | balanced
            'distance_filter_m' => (int) env('TRACKING_GO_OUT_DISTANCE_M', 20),
            'moving_interval_s' => (int) env('TRACKING_GO_OUT_MOVING_S', 15),
            'stationary_interval_s' => (int) env('TRACKING_GO_OUT_STATIONARY_S', 120),
            'upload_interval_s' => (int) env('TRACKING_GO_OUT_UPLOAD_S', 60),
            'upload_batch_size' => (int) env('TRACKING_GO_OUT_BATCH', 30),
        ],
        'delivery' => [
            // Customers watch delivery live, so it uploads more often than Go Out.
            'accuracy' => env('TRACKING_DELIVERY_ACCURACY', 'high'),
            'distance_filter_m' => (int) env('TRACKING_DELIVERY_DISTANCE_M', 15),
            'moving_interval_s' => (int) env('TRACKING_DELIVERY_MOVING_S', 8),
            'stationary_interval_s' => (int) env('TRACKING_DELIVERY_STATIONARY_S', 60),
            'upload_interval_s' => (int) env('TRACKING_DELIVERY_UPLOAD_S', 15),
            'upload_batch_size' => (int) env('TRACKING_DELIVERY_BATCH', 10),
        ],
    ],

    'filter' => [
        // Drop fixes worse than this (0/unknown accuracy is kept).
        'max_accuracy_m' => (int) env('TRACKING_MAX_ACCURACY_M', 100),
        // A point closer than this to the previous kept point is jitter...
        'min_distance_m' => (int) env('TRACKING_MIN_DISTANCE_M', 8),
        // ...unless this much time passed (keeps a stationary heartbeat).
        'stationary_heartbeat_s' => (int) env('TRACKING_STATIONARY_HEARTBEAT_S', 120),
        // Faster than this between two points is a GPS jump, not real movement.
        'max_speed_kmh' => (int) env('TRACKING_MAX_SPEED_KMH', 200),
    ],

    // Go Out points live in the entry JSON; longer trips are thinned, never cut.
    'go_out_max_points' => (int) env('TRACKING_GO_OUT_MAX_POINTS', 2000),
];
