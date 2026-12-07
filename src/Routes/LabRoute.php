<?php

namespace SRC\Routes;

use SRC\Middleware\Auth;
use SRC\Controllers\LabController;

class LabRoute
{
    public static function register()
    {
        global $prefix;
        $prefix = "/cison/v1/lab";

        register_rest_route($prefix, "/groups", [
            'methods' => "GET",
            'callback' => [LabController::class, 'get_group_name'],
            'permission_callback' => [Auth::class, 'jwt']
        ]);

        register_rest_route($prefix, "/users", [
            'methods' => "GET",
            'callback' => [LabController::class, 'get_users_by_bp_type'],
            'permission_callback' => [Auth::class, 'jwt'],
            'args' => [
                'bp_type' => [
                    'required' => true,
                    'validate_callback' => function ($param) {
                        return is_string($param) && $param !== '';
                    },
                ],
            ],
        ]);
    }
}