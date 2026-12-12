<?php

// Rules on the whole code base, checked by every test run.

arch('no debugging leftovers (dd, dump, var_dump…)')
    ->preset()->php();

arch('no insecure functions (eval, md5, rand…)')
    ->preset()->security()
    // SuiteCRM stores the bcrypt of the md5: its format, not our choice.
    ->ignoring('App\Support\SuiteCrmPassword');

arch('business operations are final actions with a single handle()')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal()
    ->toHaveMethod('handle')
    // Fortify's contracts name their method (reset…), not handle().
    ->ignoring('App\Actions\Fortify');
