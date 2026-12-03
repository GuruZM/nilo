<?php

it('reports the web app version without signing in', function () {
    config(['app.version' => '2.4']);

    $this->getJson(route('api.v1.version'))
        ->assertSuccessful()
        ->assertExactJson(['version' => '2.4']);
});
