<?php
return [
    // Default is local simulation. Real submission also requires explicit ALLOW_LIVE.
    'mode'=>env('RUI_SMS_MODE','mock'),
    'allow_live'=>env('RUI_SMS_ALLOW_LIVE',false),
    'mch_id'=>env('RUI_SMS_MCH_ID',''),
    'app_id'=>env('RUI_SMS_APP_ID',''),
    'app_key'=>env('RUI_SMS_APP_KEY',''),
    // Empty means no number restriction. Set a test allowlist before live acceptance.
    'test_phones'=>env('RUI_SMS_TEST_PHONES',''),
    // Only provider-confirmed, retryable rejection codes explicitly verified by the operator.
    'retry_codes'=>env('RUI_SMS_RETRY_CODES',''),
    'timezone'=>'Asia/Shanghai',
];
