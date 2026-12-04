<?php

namespace App\Http\Controllers\Admin;

/** Mobile-app accounts (user_type = mobile): same screens as admin users, without panel roles. */
class MobileUserController extends UserController
{
    protected string $userType = 'mobile';

    protected string $prefix = 'mobile-users';

    protected string $title = 'User Mobile';

    protected bool $withRoles = false;
}
