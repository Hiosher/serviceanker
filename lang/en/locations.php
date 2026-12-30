<?php
declare(strict_types=1);

/**
 * Hierarchical Locations & Rooms (F-126) – English.
 */
return [
    'page_title'    => 'Locations & Rooms',
    'nav_label'     => 'Locations & Rooms',
    'btn_open_cmdb' => 'CMDB Inventory',
    'btn_new_site'  => 'New Site',

    'stats' => [
        'total'     => '{count} entries',
        'sites'     => '{count} sites',
        'buildings' => '{count} buildings',
        'floors'    => '{count} floors',
        'rooms'     => '{count} rooms',
    ],

    'filter' => [
        'search_label'   => 'Search',
        'search_ph'      => 'Name, code, path, or note...',
        'site_label'     => 'Site',
        'all_sites'      => 'All Sites',
        'building_label' => 'Building',
        'all_buildings'  => 'All Buildings',
        'type_label'     => 'Level',
        'all_types'      => 'All Levels',
        'status_label'   => 'Status',
        'all_statuses'   => 'All Statuses',
        'btn_apply'      => 'Filter',
        'btn_reset'      => 'Reset',
    ],

    'status' => [
        'active'   => 'Active',
        'inactive' => 'Deactivated',
    ],

    'table' => [
        'col_name'            => 'Location / Hierarchy',
        'col_type'            => 'Level',
        'col_code'            => 'Code',
        'col_usage'           => 'Usage',
        'col_status'          => 'Status',
        'col_actions'         => 'Actions',
        'empty'               => 'No locations have been created yet. Start by adding a site (e.g. Headquarters).',
        'empty_filtered'      => 'No locations match the selected filter criteria.',
        'usage_cis'           => '{count} CIs',
        'usage_users'         => '{count} users',
        'usage_children'      => '{count} sub-levels',
        'usage_none'          => 'Unused',
        'btn_add_child_title' => 'Add sub-level ({type})',
        'btn_edit'            => 'Edit',
        'btn_activate'        => 'Activate',
        'btn_deactivate'      => 'Deactivate',
        'btn_delete'          => 'Delete',
    ],

    'confirm_delete'       => 'Do you want to permanently delete location "{name}"?',
    'confirm_delete_title' => 'Delete Location',
    'confirm_delete_btn'   => 'Delete permanently',

    'modal' => [
        'create_title' => 'Create New Location',
        'edit_title'   => 'Edit Location',
        'btn_close'    => 'Close',
        'btn_cancel'   => 'Cancel',
        'btn_save'     => 'Save',
    ],

    'form' => [
        'type_label'       => 'Level *',
        'parent_label'     => 'Parent Location',
        'parent_none'      => '– No parent location (Top level) –',
        'name_label'       => 'Name *',
        'name_ph'          => 'e.g. Headquarters, Building B, 2nd Floor, Room 214',
        'code_label'       => 'Code (Optional)',
        'code_ph'          => 'e.g. HQ, BLD-B, R-214',
        'description_label'=> 'Address / Directions (Optional)',
        'description_ph'   => 'e.g. 123 Main St or North wing next to elevator',
        'sort_order_label' => 'Sort Order',
        'status_label'     => 'Status',
    ],

    'messages' => [
        'created'     => 'Location "{name}" has been created.',
        'updated'     => 'Location "{name}" has been updated.',
        'activated'   => 'Location "{name}" has been activated.',
        'deactivated' => 'Location "{name}" has been deactivated.',
        'deleted'     => 'Location has been permanently deleted.',
        'save_error'  => 'Could not save location: {message}',
    ],

    'errors' => [
        'not_found'                      => 'The selected location was not found.',
        'inactive'                       => 'The selected location (or a parent level) is deactivated.',
        'duplicate_name'                 => 'A location with the same name already exists at this level.',
        'type_change_blocked_by_children'=> 'The level cannot be changed while child entries are incompatible with it.',
        'parent_required'                => 'A parent location must be selected for this level.',
        'parent_not_found'               => 'The selected parent location does not exist.',
        'parent_inactive'                => 'The parent location is deactivated and must be activated first.',
        'invalid_hierarchy'              => 'Level "{type}" cannot be placed under "{parent_type}".',
        'cycle_detected'                 => 'A location cannot be assigned to itself or one of its own descendants.',
        'delete_blocked_children'        => 'Cannot delete: {count} sub-levels are still assigned. Please remove or deactivate them first.',
        'delete_blocked_cis'             => 'Cannot delete: {count} CMDB assets are still linked to this location. Please deactivate it instead.',
        'delete_blocked_users'           => 'Cannot delete: {count} users are still linked to this location. Please deactivate it instead.',
        'invalid_name'                   => 'Please enter a valid name (1 to 150 characters).',
        'invalid_code'                   => 'The code must not exceed 50 characters.',
        'invalid_description'            => 'The description must not exceed 500 characters.',
    ],
];
