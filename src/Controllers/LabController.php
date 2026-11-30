<?php

namespace SRC\Controllers;
use WP_REST_Request;
use WP_Error;

class LabController
{

    public static function get_group_name(WP_REST_Request $request)
    {
        $user_id = absint($request->get_param('user_id'));

        $user = get_userdata($user_id);
        if (!$user) {
            return new WP_Error('invalid_user', 'The specified user does not exist.', array('status' => 404));
        }

        if (!function_exists('bp_xprofile_get_groups')) {
            return [];
        }

        if ($user_id === 1) {
            return new WP_Error('protected_user', 'Action denied: Cannot downgrade the primary administrator.', array('status' => 403));
        }

        $groups = bp_xprofile_get_groups([
            'user_id' => $user_id,
            'fetch_fields' => true,
            'fetch_field_data' => true,
            'hide_empty_groups' => false,
            'hide_empty_fields' => true,
        ]);

        $group_name = [];
        $all_user_meta = get_user_meta($user_id);


        foreach ($groups as $group) {
            // $group_name[] = $group->name;
            $values = [];

            foreach ($group->fields as $field) {
                $row_index = (int) bp_xprofile_get_meta($field->id, 'field', '_clone_index', true);
                $value = maybe_unserialize($field->data->value);

                $values[$row_index][$field->name] = $value;
            }
            $group_name[$group->name] = $values;
        }
        $group_name["Everything"] = $all_user_meta;

        return $group_name;
    }
}