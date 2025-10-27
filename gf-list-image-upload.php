<?php
/**
 * Plugin Name: Gravity Forms List Field Image Upload
 * Description: Converts Gravity Forms list field columns to image upload fields with preview and media library integration
 * Version: 1.0.2
 * Author: Ahsan Riaz
 * Text Domain: gf-list-image-upload
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('GF_LIST_IMAGE_UPLOAD_VERSION', '1.0.2');
define('GF_LIST_IMAGE_UPLOAD_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GF_LIST_IMAGE_UPLOAD_PLUGIN_PATH', plugin_dir_path(__FILE__));

// Debug function
function gf_image_upload_debug($message) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('GF Image Upload: ' . $message);
    }
}

// Main plugin class
class GF_List_Image_Upload {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('init', array($this, 'init'));
        add_action('admin_init', array($this, 'check_requirements'));
        add_action('admin_notices', array($this, 'debug_notice'));
    }
    
    public function debug_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $screen = get_current_screen();
        if ($screen && $screen->id === 'forms_page_gf-list-image-upload') {
            echo '<div class="notice notice-info"><p><strong>Debug Info:</strong> Plugin loaded successfully. GF Version: ' . (class_exists('GFCommon') ? GFCommon::$version : 'Not found') . '</p></div>';
        }
    }
    
    public function check_requirements() {
        if (!class_exists('GFForms')) {
            add_action('admin_notices', array($this, 'gf_missing_notice'));
            return false;
        }
        
        return true;
    }
    
    public function init() {
        gf_image_upload_debug('Plugin init started');
        
        if (!$this->check_requirements()) {
            return;
        }
        
        gf_image_upload_debug('Requirements check passed');
        
        $this->init_hooks();
        
        if (is_admin()) {
            add_action('admin_menu', array($this, 'add_admin_menu'), 20);
            gf_image_upload_debug('Admin menu hook added');
        }
    }
    
    private function init_hooks() {
        // Frontend hooks
        add_action('gform_enqueue_scripts', array($this, 'enqueue_scripts'), 10, 2);
        add_filter('gform_field_validation', array($this, 'validate_image_uploads'), 10, 4);
        add_action('gform_after_submission', array($this, 'handle_image_uploads'), 10, 2);
        add_action('gform_delete_entry', array($this, 'cleanup_entry_images'));
        
        // AJAX hooks for image upload
        add_action('wp_ajax_gf_upload_list_image', array($this, 'ajax_upload_image'));
        add_action('wp_ajax_nopriv_gf_upload_list_image', array($this, 'ajax_upload_image'));
        add_action('wp_ajax_gf_delete_list_image', array($this, 'ajax_delete_image'));
        add_action('wp_ajax_nopriv_gf_delete_list_image', array($this, 'ajax_delete_image'));
        
        // Admin AJAX
        if (is_admin()) {
            add_action('wp_ajax_gf_get_form_fields', array($this, 'ajax_get_form_fields'));
        }
        
        // Shortcode
        add_shortcode('gf_entry_images', array($this, 'display_entry_images_shortcode'));
        
        gf_image_upload_debug('Hooks initialized');
    }
    
    public function gf_missing_notice() {
        echo '<div class="notice notice-error"><p>' . 
             __('Gravity Forms List Field Image Upload requires Gravity Forms to be installed and activated.', 'gf-list-image-upload') . 
             '</p></div>';
    }
    
    public function add_admin_menu() {
        gf_image_upload_debug('add_admin_menu called');
        
        $has_permission = false;
        
        if (current_user_can('manage_options')) {
            $has_permission = true;
            $capability = 'manage_options';
        } elseif (class_exists('GFCommon') && GFCommon::current_user_can_any('gravityforms_edit_forms')) {
            $has_permission = true;
            $capability = 'gravityforms_edit_forms';
        } elseif (current_user_can('edit_posts')) {
            $has_permission = true;
            $capability = 'edit_posts';
        }
        
        if (!$has_permission) {
            gf_image_upload_debug('User does not have required permissions');
            return;
        }
        
        gf_image_upload_debug('User has permission: ' . $capability);
        
        $parent_slug = 'gf_edit_forms';
        
        if (!class_exists('GFForms') || !menu_page_url($parent_slug, false)) {
            $parent_slug = 'options-general.php';
            gf_image_upload_debug('Using Settings menu as fallback');
        }
        
        $page = add_submenu_page(
            $parent_slug,
            __('List Image Upload', 'gf-list-image-upload'),
            __('List Image Upload', 'gf-list-image-upload'),
            $capability,
            'gf-list-image-upload',
            array($this, 'admin_page')
        );
        
        if ($page) {
            gf_image_upload_debug('Admin page added successfully: ' . $page);
        } else {
            gf_image_upload_debug('Failed to add admin page');
        }
        
        add_menu_page(
            __('GF Image Upload', 'gf-list-image-upload'),
            __('GF Image Upload', 'gf-list-image-upload'),
            $capability,
            'gf-image-upload-main',
            array($this, 'admin_page'),
            'dashicons-images-alt2',
            30
        );
        
        gf_image_upload_debug('Standalone menu page added');
    }
    
    public function admin_page() {
        gf_image_upload_debug('Admin page accessed');
        
        if (isset($_POST['submit']) && check_admin_referer('gf_list_image_upload_settings')) {
            $settings = array();
            if (isset($_POST['gf_list_image_upload_settings'])) {
                $settings = $_POST['gf_list_image_upload_settings'];
                $settings['max_file_size'] = absint($settings['max_file_size'] ?? 3);
                $settings['allowed_types'] = sanitize_text_field($settings['allowed_types'] ?? 'jpg,jpeg,png');
                
                if (isset($settings['form_configs']) && is_array($settings['form_configs'])) {
                    $clean_configs = array();
                    foreach ($settings['form_configs'] as $config) {
                        if (!empty($config['form_id']) && !empty($config['field_id'])) {
                            $clean_configs[] = array(
                                'form_id' => sanitize_text_field($config['form_id']),
                                'field_id' => sanitize_text_field($config['field_id']),
                                'column' => sanitize_text_field($config['column'] ?? '2')
                            );
                        }
                    }
                    $settings['form_configs'] = $clean_configs;
                }
            }
            
            update_option('gf_list_image_upload_settings', $settings);
            echo '<div class="notice notice-success"><p>' . __('Settings saved successfully!', 'gf-list-image-upload') . '</p></div>';
        }
        
        $settings = get_option('gf_list_image_upload_settings', array());
        
        $forms = array();
        if (class_exists('GFAPI')) {
            $forms = GFAPI::get_forms();
            if (is_wp_error($forms)) {
                $forms = array();
            }
        }
        
        ?>
        <div class="wrap">
            <h1><?php _e('Gravity Forms List Field Image Upload Settings', 'gf-list-image-upload'); ?></h1>
            
            <div class="notice notice-info">
                <p><strong>Plugin Status:</strong></p>
                <ul>
                    <li>Gravity Forms: <?php echo class_exists('GFForms') ? '✅ Active' : '❌ Not Found'; ?></li>
                    <li>Forms Available: <?php echo count($forms); ?></li>
                    <li>Plugin Version: <?php echo GF_LIST_IMAGE_UPLOAD_VERSION; ?></li>
                </ul>
            </div>
            
            <?php if (empty($forms)) : ?>
                <div class="notice notice-warning">
                    <p><?php _e('No Gravity Forms found. Please create a form with a List field first.', 'gf-list-image-upload'); ?></p>
                    <p><a href="<?php echo admin_url('admin.php?page=gf_new_form'); ?>" class="button">Create New Form</a></p>
                </div>
            <?php endif; ?>
            
            <form method="post" action="">
                <?php wp_nonce_field('gf_list_image_upload_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Global Settings', 'gf-list-image-upload'); ?></th>
                        <td>
                            <label>
                                <input type="number" name="gf_list_image_upload_settings[max_file_size]" 
                                       value="<?php echo esc_attr($settings['max_file_size'] ?? 3); ?>" 
                                       min="1" max="100" /> MB
                                <?php _e('Maximum file size', 'gf-list-image-upload'); ?>
                            </label><br><br>
                            
                            <label>
                                <input type="text" name="gf_list_image_upload_settings[allowed_types]" 
                                       value="<?php echo esc_attr($settings['allowed_types'] ?? 'jpg,jpeg,png'); ?>" 
                                       class="regular-text" />
                                <?php _e('Allowed file types (comma-separated)', 'gf-list-image-upload'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <?php if (!empty($forms)) : ?>
                    <tr>
                        <th scope="row"><?php _e('Form Field Configuration', 'gf-list-image-upload'); ?></th>
                        <td>
                            <div id="form-field-configs">
                                <?php
                                $configs = $settings['form_configs'] ?? array();
                                if (empty($configs)) {
                                    $configs = array(array('form_id' => '', 'field_id' => '', 'column' => '2'));
                                }
                                
                                foreach ($configs as $index => $config) {
                                    $this->render_config_row($index, $config, $forms);
                                }
                                ?>
                            </div>
                            <button type="button" id="add-config" class="button"><?php _e('Add Configuration', 'gf-list-image-upload'); ?></button>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>
                
                <?php submit_button(); ?>
            </form>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            let configIndex = <?php echo count($configs); ?>;
            
            $('#add-config').on('click', function() {
                const template = `
                    <div class="config-row" style="margin-bottom: 15px; padding: 15px; border: 1px solid #ddd; border-radius: 4px; background: #f9f9f9;">
                        <select name="gf_list_image_upload_settings[form_configs][${configIndex}][form_id]" class="form-select" style="margin-right: 10px;">
                            <option value=""><?php _e('Select Form', 'gf-list-image-upload'); ?></option>
                            <?php foreach ($forms as $form) : ?>
                                <option value="<?php echo $form['id']; ?>"><?php echo esc_html($form['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        
                        <select name="gf_list_image_upload_settings[form_configs][${configIndex}][field_id]" class="field-select" style="margin-right: 10px;">
                            <option value=""><?php _e('Select Field', 'gf-list-image-upload'); ?></option>
                        </select>
                        
                        <select name="gf_list_image_upload_settings[form_configs][${configIndex}][column]" style="margin-right: 10px;">
                            <option value="1"><?php _e('Column 1', 'gf-list-image-upload'); ?></option>
                            <option value="2" selected><?php _e('Column 2', 'gf-list-image-upload'); ?></option>
                            <option value="3"><?php _e('Column 3', 'gf-list-image-upload'); ?></option>
                        </select>
                        
                        <button type="button" class="button remove-config"><?php _e('Remove', 'gf-list-image-upload'); ?></button>
                    </div>
                `;
                
                $('#form-field-configs').append(template);
                configIndex++;
            });
            
            $(document).on('click', '.remove-config', function() {
                $(this).closest('.config-row').remove();
            });
            
            $(document).on('change', '.form-select', function() {
                const formId = $(this).val();
                const fieldSelect = $(this).siblings('.field-select');
                
                if (formId) {
                    $.post(ajaxurl, {
                        action: 'gf_get_form_fields',
                        form_id: formId,
                        nonce: '<?php echo wp_create_nonce('gf_get_form_fields'); ?>'
                    }, function(response) {
                        if (response.success) {
                            fieldSelect.empty().append('<option value=""><?php _e('Select Field', 'gf-list-image-upload'); ?></option>');
                            $.each(response.data, function(id, label) {
                                fieldSelect.append(`<option value="${id}">${label}</option>`);
                            });
                        }
                    });
                } else {
                    fieldSelect.empty().append('<option value=""><?php _e('Select Field', 'gf-list-image-upload'); ?></option>');
                }
            });
        });
        </script>
        
        <style>
        .config-row { background: #f9f9f9; position: relative; }
        .form-table select { min-width: 150px; }
        .notice ul { margin: 10px 0; }
        .notice li { margin: 5px 0; }
        </style>
        <?php
    }
    
    private function render_config_row($index, $config, $forms) {
        ?>
        <div class="config-row" style="margin-bottom: 15px; padding: 15px; border: 1px solid #ddd; border-radius: 4px; background: #f9f9f9;">
            <select name="gf_list_image_upload_settings[form_configs][<?php echo $index; ?>][form_id]" class="form-select" style="margin-right: 10px;">
                <option value=""><?php _e('Select Form', 'gf-list-image-upload'); ?></option>
                <?php foreach ($forms as $form) : ?>
                    <option value="<?php echo $form['id']; ?>" <?php selected($config['form_id'] ?? '', $form['id']); ?>>
                        <?php echo esc_html($form['title']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="gf_list_image_upload_settings[form_configs][<?php echo $index; ?>][field_id]" class="field-select" style="margin-right: 10px;">
                <option value=""><?php _e('Select Field', 'gf-list-image-upload'); ?></option>
                <?php
                if (!empty($config['form_id'])) {
                    $form = GFAPI::get_form($config['form_id']);
                    if ($form && !is_wp_error($form)) {
                        foreach ($form['fields'] as $field) {
                            if ($field->type === 'list') {
                                echo '<option value="' . $field->id . '"' . selected($config['field_id'] ?? '', $field->id, false) . '>' . 
                                     esc_html($field->label) . ' (ID: ' . $field->id . ')</option>';
                            }
                        }
                    }
                }
                ?>
            </select>
            
            <select name="gf_list_image_upload_settings[form_configs][<?php echo $index; ?>][column]" style="margin-right: 10px;">
                <option value="1" <?php selected($config['column'] ?? '', '1'); ?>><?php _e('Column 1', 'gf-list-image-upload'); ?></option>
                <option value="2" <?php selected($config['column'] ?? '2', '2'); ?>><?php _e('Column 2', 'gf-list-image-upload'); ?></option>
                <option value="3" <?php selected($config['column'] ?? '', '3'); ?>><?php _e('Column 3', 'gf-list-image-upload'); ?></option>
            </select>
            
            <button type="button" class="button remove-config"><?php _e('Remove', 'gf-list-image-upload'); ?></button>
        </div>
        <?php
    }
    
    public function ajax_get_form_fields() {
        if (!GFCommon::current_user_can_any('gravityforms_edit_forms')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        if (!check_ajax_referer('gf_get_form_fields', 'nonce', false)) {
            wp_send_json_error('Invalid nonce');
        }
        
        $form_id = sanitize_text_field($_POST['form_id'] ?? '');
        if (empty($form_id)) {
            wp_send_json_error('No form ID provided');
        }
        
        $form = GFAPI::get_form($form_id);
        
        $fields = array();
        if ($form && is_array($form['fields'])) {
            foreach ($form['fields'] as $field) {
                if ($field->type === 'list') {
                    $fields[$field->id] = $field->label . ' (ID: ' . $field->id . ')';
                }
            }
        }
        
        wp_send_json_success($fields);
    }
    
    public function ajax_upload_image() {
        if (!check_ajax_referer('gf_image_upload_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Invalid security token'));
        }
        
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(array('message' => 'No file uploaded or upload error'));
        }
        
        $settings = get_option('gf_list_image_upload_settings', array());
        $max_size = ($settings['max_file_size'] ?? 3) * 1024 * 1024;
        $allowed_types = array_map('trim', explode(',', $settings['allowed_types'] ?? 'jpg,jpeg,png'));
        
        $file = $_FILES['file'];
        
        if ($file['size'] > $max_size) {
            wp_send_json_error(array('message' => sprintf('File size exceeds %dMB limit', $settings['max_file_size'] ?? 3)));
        }
        
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($extension, $allowed_types)) {
            wp_send_json_error(array('message' => 'Invalid file type'));
        }
        
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        
        $upload_overrides = array(
            'test_form' => false,
            'test_type' => true
        );
        
        $uploaded_file = wp_handle_upload($file, $upload_overrides);
        
        if (isset($uploaded_file['error'])) {
            wp_send_json_error(array('message' => $uploaded_file['error']));
        }
        
        $attachment = array(
            'guid' => $uploaded_file['url'],
            'post_mime_type' => $uploaded_file['type'],
            'post_title' => sanitize_file_name(pathinfo($file['name'], PATHINFO_FILENAME)),
            'post_content' => '',
            'post_status' => 'inherit'
        );
        
        $attachment_id = wp_insert_attachment($attachment, $uploaded_file['file']);
        
        if (is_wp_error($attachment_id)) {
            wp_send_json_error(array('message' => 'Failed to create attachment'));
        }
        
        $attachment_data = wp_generate_attachment_metadata($attachment_id, $uploaded_file['file']);
        wp_update_attachment_metadata($attachment_id, $attachment_data);
        
        update_post_meta($attachment_id, '_gf_field_id', sanitize_text_field($_POST['field_id'] ?? ''));
        update_post_meta($attachment_id, '_gf_form_id', sanitize_text_field($_POST['form_id'] ?? ''));
        update_post_meta($attachment_id, '_gf_temp_upload', '1');
        
        $image_data = wp_get_attachment_metadata($attachment_id);
        
        wp_send_json_success(array(
            'attachment_id' => $attachment_id,
            'url' => wp_get_attachment_url($attachment_id),
            'filename' => basename($uploaded_file['file']),
            'filesize' => filesize($uploaded_file['file']),
            'width' => $image_data['width'] ?? null,
            'height' => $image_data['height'] ?? null
        ));
    }
    
    public function ajax_delete_image() {
        if (!check_ajax_referer('gf_image_upload_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Invalid security token'));
        }
        
        $image_url = sanitize_text_field($_POST['image_url'] ?? '');
        
        if (empty($image_url)) {
            wp_send_json_error(array('message' => 'No image URL provided'));
        }
        
        $attachment_id = attachment_url_to_postid($image_url);
        
        if ($attachment_id) {
            $is_temp = get_post_meta($attachment_id, '_gf_temp_upload', true);
            
            if ($is_temp === '1') {
                wp_delete_attachment($attachment_id, true);
                wp_send_json_success(array('message' => 'Image deleted'));
            } else {
                wp_send_json_success(array('message' => 'Image retained'));
            }
        }
        
        wp_send_json_success(array('message' => 'Image removed'));
    }
    
    public function enqueue_scripts($form, $is_ajax) {  
        $settings = get_option('gf_list_image_upload_settings', array());
        $form_configs = $settings['form_configs'] ?? array();
        $has_image_fields = false;
        $current_configs = array();
        
        foreach ($form_configs as $config) {
            if ($config['form_id'] == $form['id'] && !empty($config['field_id'])) {
                $has_image_fields = true;
                $current_configs[] = $config;
            }
        }
        
        if (!$has_image_fields) {
            return;
        }
        
        wp_enqueue_script('jquery');
        wp_enqueue_script(
            'gf-list-image-upload',
            GF_LIST_IMAGE_UPLOAD_PLUGIN_URL . 'assets/gf-list-image-upload.js',
            array('jquery'),
            GF_LIST_IMAGE_UPLOAD_VERSION,
            true
        );
        
        wp_localize_script('gf-list-image-upload', 'gfImageUpload', array(
            'configs' => $current_configs,
            'orgfilesize' => $settings['max_file_size'] ?? 3,
            'maxFileSize' => ($settings['max_file_size'] ?? 3) * 1024 * 1024,
            'allowedTypes' => explode(',', $settings['allowed_types'] ?? 'jpg,jpeg,png'),
            'formId' => $form['id'],
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gf_image_upload_nonce'),
            'strings' => array(
                'chooseImage' => __('Choose Logo', 'gf-list-image-upload'),
                'remove' => __('✖', 'gf-list-image-upload'),
                'invalidType' => __('Please select a valid image file.', 'gf-list-image-upload'),
                'fileTooLarge' => sprintf(__('File size must be less than %dMB.', 'gf-list-image-upload'), $settings['max_file_size'] ?? 3)
            )
        ));
        
        wp_enqueue_style(
            'gf-list-image-upload',
            GF_LIST_IMAGE_UPLOAD_PLUGIN_URL . 'assets/gf-list-image-upload.css',
            array(),
            time()
        );
    }
    
    public function validate_image_uploads($result, $value, $form, $field) {
        $settings = get_option('gf_list_image_upload_settings', array());
        $form_configs = $settings['form_configs'] ?? array();
        
        $field_config = null;
        foreach ($form_configs as $config) {
            if ($config['form_id'] == $form['id'] && $config['field_id'] == $field->id) {
                $field_config = $config;
                break;
            }
        }
        
        if (!$field_config || !is_array($value)) {
            return $result;
        } 
        $list_values = rgpost( 'input_' . $field_config['field_id']);
        if ( is_array( $list_values ) ) {
            foreach ( $list_values as $row_index => $row_values ) {

                // Assuming two columns in your list field (index 0 and 1)
                $field1_value = $row_values[0];
                $field2_value = $row_values[1];

                if ( empty( $field1_value ) || empty( $field2_value ) ) {
                    $result['is_valid'] = false;
                    $result['message'] = 'Both fields in each row are required.';
                    break; // Stop checking further rows if an error is found
                }
            }
        }
        return $result;
    }
    
    public function handle_image_uploads($entry, $form) {
        $settings = get_option('gf_list_image_upload_settings', array());
        $form_configs = $settings['form_configs'] ?? array();
        
        foreach ($form_configs as $config) {
            if ($config['form_id'] != $form['id'] || empty($config['field_id'])) {
                continue;
            }
            
            $field_id = $config['field_id'];
            
            if (!isset($entry[$field_id])) {
                continue;
            }
            
            $list_data = maybe_unserialize($entry[$field_id]);
            
            if (!is_array($list_data)) {
                continue;
            }
            
            $uploaded_images = array();
            
            foreach ($list_data as $row_index => $row_data) {
                $column_index = intval($config['column']) - 1;
                
                if (isset($row_data[$column_index]) && !empty($row_data[$column_index])) {
                    $image_url = $row_data[$column_index];
                    
                    $attachment_id = attachment_url_to_postid($image_url);
                    
                    if ($attachment_id) {
                        delete_post_meta($attachment_id, '_gf_temp_upload');
                        update_post_meta($attachment_id, '_gf_entry_id', $entry['id']);
                        
                        $uploaded_images[] = array(
                            'field_id' => $field_id,
                            'row_index' => $row_index,
                            'attachment_id' => $attachment_id,
                            'url' => $image_url
                        );
                    }
                }
            }
            
            if (!empty($uploaded_images)) {
                gform_update_meta($entry['id'], 'uploaded_images', $uploaded_images);
            }
        }
    }
    
    public function cleanup_entry_images($entry_id) {
        $uploaded_images = gform_get_meta($entry_id, 'uploaded_images');
        
        if (!empty($uploaded_images) && is_array($uploaded_images)) {
            foreach ($uploaded_images as $image) {
                if (isset($image['attachment_id'])) {
                    wp_delete_attachment($image['attachment_id'], true);
                }
            }
        }
    }
    
    public function display_entry_images_shortcode($atts) {
        $atts = shortcode_atts(array(
            'entry_id' => '',
            'field_id' => '',
            'size' => 'medium',
            'class' => 'gf-entry-images'
        ), $atts);
        
        if (empty($atts['entry_id'])) {
            return '';
        }
        
        $uploaded_images = gform_get_meta($atts['entry_id'], 'uploaded_images');
        
        if (empty($uploaded_images) || !is_array($uploaded_images)) {
            return '';
        }
        
        if (!empty($atts['field_id'])) {
            $uploaded_images = array_filter($uploaded_images, function($image) use ($atts) {
                return isset($image['field_id']) && $image['field_id'] == $atts['field_id'];
            });
        }
        
        if (empty($uploaded_images)) {
            return '';
        }
        
        $output = '<div class="' . esc_attr($atts['class']) . '">';
        
        foreach ($uploaded_images as $image) {
            if (isset($image['attachment_id'])) {
                $img_tag = wp_get_attachment_image($image['attachment_id'], $atts['size']);
                if ($img_tag) {
                    $output .= '<div class="gf-entry-image">' . $img_tag . '</div>';
                }
            }
        }
        
        $output .= '</div>';
        
        return $output;
    }
}

// Initialize the plugin
GF_List_Image_Upload::get_instance();

// Activation hook
register_activation_hook(__FILE__, function() {
    gf_image_upload_debug('Plugin activated');
    
    $default_settings = array(
        'max_file_size' => 3,
        'allowed_types' => 'jpg,jpeg,png',
        'form_configs' => array()
    );
    
    add_option('gf_list_image_upload_settings', $default_settings);
    
    flush_rewrite_rules();
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    gf_image_upload_debug('Plugin deactivated');
});

add_filter( 'gform_field_validation_53_1', 'validate_list_field', 10, 4 );
function validate_list_field( $result, $value, $form, $field ) {
    if ( $field->type == 'list' ) {
  
        GFCommon::log_debug( __METHOD__ . '(): List Field: ' . print_r( $value, true ) );
  
        foreach ( $value as $row_values ) {
        GFCommon::log_debug( __METHOD__ . '(): Row Value: ' . print_r( $row_values, true ) );
  
            $column_1 = rgar( $row_values, 'Type' );
            GFCommon::log_debug( __METHOD__ . '(): Column 1: ' . print_r( $column_1, true ) );
  
            $column_2 = rgar( $row_values, 'Cost' );
            GFCommon::log_debug( __METHOD__ . '(): Column 2: ' . print_r( $column_2, true ) );
  
            $column_3 = rgar( $row_values, 'Frequency' );
            GFCommon::log_debug( __METHOD__ . '(): Column 3: ' . print_r( $column_3, true ) );
  
            if ( empty( $column_1 ) || empty( $column_2 ) || empty( $column_3 ) ) {
                $has_empty_input = true;
            }
        }
  
        if ( $has_empty_input ) {
            $result['is_valid'] = false;
            $result['message']  = 'All inputs are required!';
        }
    }
  
    return $result;
}
?>