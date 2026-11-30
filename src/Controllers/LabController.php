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

        // Fetch all standard groups
        $groups = bp_xprofile_get_groups([
            'user_id' => $user_id,
            'fetch_fields' => true,
            'fetch_field_data' => true,
            'hide_empty_groups' => false,
            'hide_empty_fields' => true,
            'repeater_show_main_fields_only' => false, // Ensures cloned repeater fields are returned
        ]);

        $group_name = [];
        $all_user_meta = get_user_meta($user_id);

        foreach ($groups as $group) {
            if (empty($group->fields)) {
                continue;
            }

            $values = [];

            foreach ($group->fields as $field) {
                // Original fields have no _clone_index (casts to 0); clones are 1, 2, 3...
                $clone_index = bp_xprofile_get_meta($field->id, 'field', '_clone_index', true);
                $row_index = ('' !== $clone_index) ? (int) $clone_index : 0;

                $value = isset($field->data->value) ? maybe_unserialize($field->data->value) : '';

                $values[$row_index][$field->name] = $value;
            }

            // Re-index sequentially (0, 1, 2...) in case a middle repeater row was deleted
            $group_name[$group->name] = array_values($values);
        }

        // Explicitly guarantee Education (6) & Work Experience (5) are captured if excluded by global loop
        $repeater_group_ids = [5, 6];
        foreach ($repeater_group_ids as $rep_id) {
            $rep_groups = bp_xprofile_get_groups([
                'user_id' => $user_id,
                'profile_group_id' => $rep_id,
                'fetch_fields' => true,
                'fetch_field_data' => true,
                'hide_empty_fields' => true,
                'repeater_show_main_fields_only' => false,
            ]);

            if (!empty($rep_groups[0]) && !empty($rep_groups[0]->fields)) {
                $rep_values = [];
                foreach ($rep_groups[0]->fields as $field) {
                    $clone_index = bp_xprofile_get_meta($field->id, 'field', '_clone_index', true);
                    $row_index = ('' !== $clone_index) ? (int) $clone_index : 0;
                    $value = isset($field->data->value) ? maybe_unserialize($field->data->value) : '';

                    $rep_values[$row_index][$field->name] = $value;
                }
                $group_name[$rep_groups[0]->name] = array_values($rep_values);
            }
        }

        $group_name['Everything'] = $all_user_meta;

        return rest_ensure_response($group_name);
    }

}