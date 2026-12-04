<?php

namespace SRC\Routes;

use SRC\Config\Config;
use SRC\Controllers\UserController;
use SRC\Middleware\Auth;
use SRC\Controllers\TransactionController;


class UserRoute
{

    public static function register()
    {
        global $part_a;
        $part_a = 'cison/v1';


        register_rest_route('cison/v1', '/all-users', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getAllUsers'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/members', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getGroupMembers'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/transiting', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getTransitingMembers'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/validtransiting', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getMemebersThatAreTransitingThatHavePaid'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/hascertificate', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getMembersThatHaveCertificate'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/nocertificate', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getMembersThatDoNotHaveCertificate'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/certificate', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'allCertificate'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/user', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getUserWithUserId'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/user/profile', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getUserProfile'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/user/by-type', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getUserIdsByBpType'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/user/by-type-complete-payment', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getUserIdsByBpTypeWithCompletePayment'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/user/paid-all-dues', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'userHasPaidAllDues'],
            'permission_callback' => [Auth::class, 'jwt'],
            'args' => [
                'user_id' => [
                    'required' => true,
                    'validate_callback' => function ($param, $request, $key) {
                        return is_numeric($param) && (int) $param > 0;
                    },
                ],
            ],
        ]);
        register_rest_route('cison/v1', '/user_id', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getUserIDWithMemberId'],
            'permission_callback' => [Auth::class, 'jwt']
        ]);
        register_rest_route('cison/v1', '/validusers', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getValidUsers'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/invalidusers', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'getInvalidUsers'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/transactions', [
            'methods' => 'GET',
            'callback' => [TransactionController::class, 'get_transactions'],
            'permission_callback' => [Auth::class, 'jwt'],
            'args' => TransactionController::get_endpoint_args()
        ]);
        register_rest_route('cison/v1', '/without-profile-type', [
            'methods' => 'GET',
            'callback' => [UserController::class, 'get_registered_unsigned_users'],
            'permission_callback' => [Auth::class, 'jwt'],
        ]);
        register_rest_route('cison/v1', '/upgrade-statistician/', array(
            'methods' => 'POST',
            'callback' => [UserController::class, 'handle_statistician_upgrade_endpoint'],
            [Auth::class, 'jwt'],
            'args' => array(
                'user_id' => array(
                    'required' => true,
                    'validate_callback' => function ($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));
        register_rest_route('cison/v1', '/upgrade-fellow/', array(
            'methods' => 'POST',
            'callback' => [UserController::class, 'handle_fellow_upgrade_endpoint'],
            [Auth::class, 'jwt'],
            'args' => array(
                'user_id' => array(
                    'required' => true,
                    'validate_callback' => function ($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));
    }
}