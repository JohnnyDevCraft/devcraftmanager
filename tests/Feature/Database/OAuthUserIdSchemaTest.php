<?php

use Tests\Support\OAuthIdentifierSchema;

test('oauth user and owner id columns match the uuid users primary key on a fresh schema', function () {
    OAuthIdentifierSchema::assertMatchesUsers();
});
