<?php

use App\Http\Controllers\v1\Webhook\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Inbound webhooks (payment gateways, ERP). No auth middleware: each controller verifies the
| provider signature, stores the event idempotently, queues processing and returns 200.
| /api/v1/webhooks/{provider}
*/

Route::prefix('webhooks')->name('webhooks.')->middleware('throttle:webhooks')->group(function () {
    Route::post('payments/{gateway}', PaymentWebhookController::class)->name('payments');
});
