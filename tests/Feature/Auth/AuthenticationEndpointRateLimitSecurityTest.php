<?php

test('Fortify authentication endpoints are capped per source IP', function () {
    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->get(route('register'))->assertOk();
    }

    $this->get(route('register'))->assertTooManyRequests();
});
