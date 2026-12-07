<?php

namespace SRC\Controllers;
use WP_REST_Request;
use WP_Error;
use SRC\Config\Config;
use SRC\Utils\Money;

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

   public static function get_users_by_bp_type(WP_REST_Request $request)
{
    global $wpdb;

    $raw_bp_type = $request->get_param('bp_type');
    $bp_type = is_string($raw_bp_type) ? sanitize_key($raw_bp_type) : '';

    if ($bp_type === '') {
        return new WP_Error('invalid_bp_type', 'bp_type is required and must be a valid string.', array('status' => 400));
    }

    $term = get_term_by('slug', $bp_type, 'bp_member_type');
    if (!$term) {
        return new WP_Error('not_found', sprintf('No BP member type found with slug: %s', $bp_type), array('status' => 404));
    }

    $user_ids = get_objects_in_term((int) $term->term_id, 'bp_member_type');
    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    sort($user_ids);

    // Registered statisticians: only those that have a certificate.
    $cert_user_ids = [];
    if ($bp_type === 'registered-statistician') {
        $cert_table = Config::get('CISON_CERT_TABLE', '');
        if (empty($cert_table)) {
            $cert_table = $wpdb->prefix . 'cison_certificates';
        }

        $rows = $wpdb->get_col("SELECT DISTINCT user_id FROM {$cert_table}");
        $cert_user_ids = array_map('intval', (array) $rows);
    }

    $profiles = [];

    foreach ($user_ids as $user_id) {
        // Registered statisticians must have a certificate on record.
        if ($bp_type === 'registered-statistician' && !in_array($user_id, $cert_user_ids, true)) {
            continue;
        }

        // Student members must have completed payment.
        if ($bp_type === 'student-member' && !self::has_complete_payment($user_id)) {
            continue;
        }

        $profile_request = new WP_REST_Request('GET');
        $profile_request->set_param('user_id', $user_id);

        $profile_response = UserController::getUserProfile($profile_request);
        if (is_wp_error($profile_response)) {
            continue;
        }

        $payload = $profile_response->get_data();
        $profiles[] = isset($payload['data']) ? $payload['data'] : $payload;
    }

    return rest_ensure_response([
        'data'    => $profiles,
        'bp_type' => $bp_type,
        'status'  => 'success',
        'count'   => count($profiles),
    ], 200);
}

   private static function has_complete_payment($user_id)
{
    $member_id = function_exists('bp_get_profile_field_data')
        ? bp_get_profile_field_data(['field' => 894, 'user_id' => $user_id])
        : '';

    if (empty($member_id)) {
        return false;
    }

    $is_transiting = function_exists('bp_get_profile_field_data')
        ? (bp_get_profile_field_data(['field' => 1595, 'user_id' => $user_id]) === 'Yes')
        : false;

    $reg_year = $is_transiting
        ? 2023
        : max(2024, min((int) substr($member_id, 0, 4), CISON_CURRENT_YEAR));

    $required_fees = Money::cison_get_required_fees($is_transiting, $reg_year);
    $paid_fees = Money::cison_get_paid_fees($user_id);
    $unpaid_fees = Money::cison_get_unpaid_fees($required_fees, $paid_fees);

    return !empty($required_fees) && empty($unpaid_fees);
}


}