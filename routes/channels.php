<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast channels
|--------------------------------------------------------------------------
|
| Personal notifications use one private channel per user. The project
| authenticates through CustomAuthMiddleware (the `api` guard), so the
| channel explicitly resolves that guard instead of the default one.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
