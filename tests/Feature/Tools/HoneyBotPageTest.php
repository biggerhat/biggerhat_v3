<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows the HoneyBot documentation page to everyone', function () {
    $this->get(route('tools.honeybot'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Tools/HoneyBot'));
});
