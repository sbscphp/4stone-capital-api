<?php

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Route;

it('renders unknown endpoints in the envelope with a request id', function () {
    $this->getJson('api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJson(['success' => false, 'message' => 'This endpoint does not exist.'])
        ->assertJsonStructure(['meta' => ['request_id', 'timestamp']])
        ->assertHeader('X-Request-ID');
});

it('echoes a well-formed client request id and replaces a malformed one', function () {
    $this->getJson('api/v1/nope', ['X-Request-ID' => 'client-req-12345'])
        ->assertHeader('X-Request-ID', 'client-req-12345')
        ->assertJsonPath('meta.request_id', 'client-req-12345');

    $response = $this->getJson('api/v1/nope', ['X-Request-ID' => 'bad id <script>']);

    expect($response->headers->get('X-Request-ID'))->not->toBe('bad id <script>');
});

it('renders an ApiException with its status and safe message', function () {
    Route::middleware('api')->get('api/_test/fail', fn () => throw new ApiException('Insufficient balance.', 409));

    $this->getJson('api/_test/fail')
        ->assertStatus(409)
        ->assertJson(['success' => false, 'message' => 'Insufficient balance.']);
});

it('hides internal errors outside debug mode', function () {
    config(['app.debug' => false]);
    Route::middleware('api')->get('api/_test/boom', fn () => throw new RuntimeException('SQLSTATE secret details'));

    $this->getJson('api/_test/boom')
        ->assertStatus(500)
        ->assertJsonMissing(['message' => 'SQLSTATE secret details']);
});
