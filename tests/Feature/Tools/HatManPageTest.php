<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows The Hat Man documentation page to everyone', function () {
    $this->get(route('tools.hat_man'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Tools/HatMan'));
});
