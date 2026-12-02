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
        'user_id'                        => $user_id,
        'fetch_fields'                   => true,
        'fetch_field_data'               => true,
        'hide_empty_groups'              => false,
        'hide_empty_fields'              => true,
        'repeater_show_main_fields_only' => false, // Ensures cloned repeater fields are returned
    ]);

    $group_name    = [];
    $all_user_meta = get_user_meta($user_id);

    foreach ($groups as $group) {
        if (empty($group->fields)) {
            continue;
        }

        $values = [];

        foreach ($group->fields as $field) {
            
            $clone_index = bp_xprofile_get_meta($field->id, 'field', '_clone_index', true);
            $row_index   = ('' !== $clone_index) ? (int) $clone_index : 0;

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
            'user_id'                        => $user_id,
            'profile_group_id'               => $rep_id,
            'fetch_fields'                   => true,
            'fetch_field_data'               => true,
            'hide_empty_fields'              => true,
            'repeater_show_main_fields_only' => false,
        ]);

        if (!empty($rep_groups[0]) && !empty($rep_groups[0]->fields)) {
            $rep_values = [];
            foreach ($rep_groups[0]->fields as $field) {
                $clone_index = bp_xprofile_get_meta($field->id, 'field', '_clone_index', true);
                $row_index   = ('' !== $clone_index) ? (int) $clone_index : 0;
                $value       = isset($field->data->value) ? maybe_unserialize($field->data->value) : '';

                $rep_values[$row_index][$field->name] = $value;
            }
            $group_name[$rep_groups[0]->name] = array_values($rep_values);
        }
    }

    // =========================================================================
    // FEATURE: Resolve all Field IDs from bp_xprofile_visibility_levels
    // Maps every raw ID (including adminsonly & repeater clones) to its Name,
    // Group, Visibility, Row Index, and Saved Value.
    // =========================================================================
    $visibility_levels = get_user_meta($user_id, 'bp_xprofile_visibility_levels', true);
    $fields_by_id      = [];

    if (is_array($visibility_levels)) {
        // Cache group names by ID so we don't instantiate BP_XProfile_Group repeatedly
        $group_name_cache = [];

        foreach ($visibility_levels as $field_id => $visibility) {
            // Load the XProfile field definition directly by ID (bypasses visibility filtering)
            $field = xprofile_get_field($field_id, $user_id, false);

            if (!$field || empty($field->name)) {
                continue;
            }

            // Look up and cache the parent group's name
            $g_id = (int) $field->group_id;
            if (!isset($group_name_cache[$g_id])) {
                $g_obj                   = new BP_XProfile_Group($g_id);
                $group_name_cache[$g_id] = !empty($g_obj->name) ? $g_obj->name : 'Unknown Group';
            }

            // Retrieve the user's saved value directly for this Field ID
            $raw_value = xprofile_get_field_data($field_id, $user_id);

            // Determine repeater row position (0 = original field, 1+ = cloned entry)
            $clone_index = bp_xprofile_get_meta($field_id, 'field', '_clone_index', true);
            $row_index   = ('' !== $clone_index) ? (int) $clone_index : 0;

            $fields_by_id[$field_id] = [
                'field_id'   => (int) $field_id,
                'field_name' => $field->name,
                'group_id'   => $g_id,
                'group_name' => $group_name_cache[$g_id],
                'row_index'  => $row_index,
                'visibility' => $visibility,
                'value'      => $raw_value,
            ];

            // Backfill into $group_name if this field was hidden by adminsonly/repeater filters above
            $g_label = $group_name_cache[$g_id];
            if (!isset($group_name[$g_label][$row_index][$field->name]) && '' !== $raw_value && null !== $raw_value) {
                $group_name[$g_label][$row_index][$field->name] = $raw_value;
            }
        }
    }

    // Attach the ID-to-Field lookup map and full user meta to the final response
    $group_name['fields_by_id'] = $fields_by_id;
    $group_name['Everything']   = $all_user_meta;

    return rest_ensure_response($group_name);
}


}