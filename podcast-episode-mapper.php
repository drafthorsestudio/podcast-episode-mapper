<?php
/**
 * Plugin Name: Podcast Episode Mapper
 * Description: Map orphaned program episodes to podcast taxonomy terms
 * Version: 1.0
 * Author: Draft Horse Studio
 * Author URI: https://drafthorsestudio.com/
 * 
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Podcast_Episode_Mapper {
    
    private $program_podcast_mapping = array();
    
    public function __construct() {
        // Define the program to podcast term mapping
        $this->program_podcast_mapping = array(
            656 => 157,      // The Forum -> Podcast - All Souls Forum
            578 => 169,      // Arts Magazine -> Podcast - Arts Magazine
            27359 => 352,    // Artspeak Radio -> Podcast - Artspeak Radio
            76328 => 944,    // Cowtown Conversations -> Podcast - Cowtown Conversations
            586 => 158,      // EcoRadio KC -> Podcast - Eco Radio KC
            718 => 252,      // Every Woman -> Podcast - Every Woman
            27355 => 201,    // Freeze Frame -> Podcast - Freeze Frame
            662 => 159,      // Heartland Labor Forum -> Podcast - Heartland Labor Forum
            569 => 156,      // Jaws of Justice Radio -> Podcast - Jaws of Justice Radio
            128281 => 2061,  // Kansas City Actors Radio Theatre -> Podcast - KCART
            604 => 4678,     // Law and Disorder -> Podcast - Law and Disorder
            652 => 2062,     // Making Contact -> Podcast - Making Contact
            112637 => 1592,  // MOCSA StoryShare -> Podcast - MOCSA StoryShare
            538 => 663,      // Native Spirit Radio -> Podcast - Native Spirit Radio
            136324 => 2774,  // Next Step Forward -> Podcast - Next Step Forward
            32457 => 344,    // Radio Active Magazine -> Podcast - Radio Active Magazine
            87118 => 1000,   // River City Chautauqua -> Podcast - River City Chautauqua
            1547 => 200,     // Take Two -> Podcast - Take Two
            712 => 160,      // The Tenth Voice (LGBTQIA) -> Podcast - The Tenth Voice
            127884 => 2091,  // Understanding Israel Palestine -> Podcast - Understanding Israel Palestine
            720 => 174,      // Urban Connections -> Podcast - Urban Connections
        );
        
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'wp_ajax_get_orphaned_episodes', array( $this, 'ajax_get_orphaned_episodes' ) );
        add_action( 'wp_ajax_apply_podcast_taxonomy', array( $this, 'ajax_apply_podcast_taxonomy' ) );
        add_action( 'wp_ajax_get_suggested_term', array( $this, 'ajax_get_suggested_term' ) );
    }
    
    /**
     * Add admin menu page
     */
    public function add_admin_menu() {
        add_menu_page(
            'Podcast Episode Mapper',
            'Episode Mapper',
            'manage_options',
            'podcast-episode-mapper',
            array( $this, 'render_admin_page' ),
            'dashicons-category',
            30
        );
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts( $hook ) {
        if ( 'toplevel_page_podcast-episode-mapper' !== $hook ) {
            return;
        }
        
        wp_enqueue_script( 'podcast-mapper-js', plugin_dir_url( __FILE__ ) . 'script.js', array( 'jquery' ), '1.0', true );
        
        wp_localize_script( 'podcast-mapper-js', 'podcastMapper', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'podcast_mapper_nonce' )
        ) );
    }
    
    /**
     * Get programs with orphaned episodes (only those in our mapping)
     */
    private function get_programs_with_orphaned_episodes() {
        if ( ! function_exists( 'toolset_get_related_posts' ) ) {
            return array();
        }
        
        $episode_args = array(
            'post_type'      => 'program-episodes',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'meta_query'     => array(
                array(
                    'key'     => 'enclosure',
                    'value'   => 'blubrry',
                    'compare' => 'LIKE'
                )
            ),
            'tax_query'      => array(
                array(
                    'taxonomy' => 'podcasts',
                    'operator' => 'NOT EXISTS'
                )
            )
        );
        
        $episode_ids = get_posts( $episode_args );
        
        if ( empty( $episode_ids ) ) {
            return array();
        }
        
        $programs_data = array();
        
        foreach ( $episode_ids as $episode_id ) {
            $related_programs = toolset_get_related_posts(
                $episode_id,
                'program_program-episodes',
                array(
                    'query_by_role' => 'child',
                    'role_to_return' => 'parent',
                    'return' => 'post_object'
                )
            );
            
            if ( ! empty( $related_programs ) && is_array( $related_programs ) ) {
                foreach ( $related_programs as $program ) {
                    if ( isset( $program->ID ) && isset( $program->post_title ) ) {
                        // Only include programs that are in our mapping
                        if ( array_key_exists( $program->ID, $this->program_podcast_mapping ) ) {
                            $programs_data[ $program->ID ] = $program->post_title;
                        }
                    }
                }
            }
        }
        
        asort( $programs_data );
        return $programs_data;
    }
    
    /**
     * Get podcast terms
     */
    private function get_podcast_terms() {
        $terms = get_terms( array(
            'taxonomy'   => 'podcasts',
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC'
        ) );
        
        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return array();
        }
        
        $podcast_terms = array();
        foreach ( $terms as $term ) {
            $podcast_terms[ $term->term_id ] = $term->name;
        }
        
        return $podcast_terms;
    }
    
    /**
     * Render the admin page
     */
    public function render_admin_page() {
        if ( ! function_exists( 'toolset_get_related_posts' ) ) {
            echo '<div class="wrap"><h1>Podcast Episode Mapper</h1>';
            echo '<div class="notice notice-error"><p>Toolset Types plugin is required for this plugin to work.</p></div>';
            echo '</div>';
            return;
        }
        
        $programs = $this->get_programs_with_orphaned_episodes();
        $podcast_terms = $this->get_podcast_terms();
        ?>
        
        <div class="wrap">
            <h1>Podcast Episode Mapper</h1>
            <p>Select a program to view and categorize its orphaned episodes. The correct podcast term will be automatically suggested based on the program.</p>
            
            <div class="podcast-mapper-container">
                <div class="mapper-controls">
                    <label for="program-select"><strong>Select Program:</strong></label>
                    <select id="program-select" name="program_id">
                        <option value="">-- Choose a Program --</option>
                        <?php foreach ( $programs as $program_id => $program_title ) : ?>
                            <option value="<?php echo esc_attr( $program_id ); ?>">
                                <?php echo esc_html( $program_title ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <?php if ( empty( $programs ) ) : ?>
                        <p style="color: #46b450; font-weight: bold; margin-top: 10px;">
                            ✓ No orphaned episodes found! All episodes have been properly categorized.
                        </p>
                    <?php endif; ?>
                </div>
                
                <div id="mapper-results" style="display: none;">
                    <div class="mapper-grid">
                        <div class="episodes-column">
                            <h3>Orphaned Episodes</h3>
                            <div class="select-all-controls">
                                <label>
                                    <input type="checkbox" id="select-all"> Select All
                                </label>
                                <button type="button" id="unselect-all" class="button">Unselect All</button>
                            </div>
                            <div id="episodes-list"></div>
                        </div>
                        
                        <div class="podcast-column">
                            <h3>Assign Podcast Term</h3>
                            <div id="suggested-term-notice" style="display: none; background: #e7f7e7; padding: 10px; margin-bottom: 15px; border-left: 4px solid #46b450; border-radius: 3px;">
                                <strong>✓ Suggested:</strong> <span id="suggested-term-name"></span>
                            </div>
                            <label for="podcast-term-select"><strong>Podcast Category:</strong></label>
                            <select id="podcast-term-select" name="podcast_term_id">
                                <option value="">-- Choose a Podcast Term --</option>
                                <?php foreach ( $podcast_terms as $term_id => $term_name ) : ?>
                                    <option value="<?php echo esc_attr( $term_id ); ?>">
                                        <?php echo esc_html( $term_name ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mapper-actions">
                        <button type="button" id="apply-taxonomy" class="button button-primary button-large">
                            Apply Podcast Taxonomy
                        </button>
                        <span id="mapper-message"></span>
                    </div>
                </div>
            </div>
        </div>
        
        <style>
        .podcast-mapper-container {
            margin-top: 20px;
            background: #fff;
            padding: 20px;
            border: 1px solid #ccd0d4;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }
        .mapper-controls {
            margin-bottom: 20px;
        }
        .mapper-controls label {
            display: block;
            margin-bottom: 5px;
        }
        .mapper-controls select {
            min-width: 300px;
            padding: 8px;
            font-size: 14px;
        }
        .mapper-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            margin-top: 20px;
        }
        .episodes-column h3,
        .podcast-column h3 {
            margin-top: 0;
            border-bottom: 2px solid #0073aa;
            padding-bottom: 10px;
        }
        .select-all-controls {
            margin-bottom: 15px;
            padding: 10px;
            background: #f0f0f1;
            border-radius: 3px;
        }
        .select-all-controls label {
            margin-right: 15px;
        }
        #episodes-list {
            max-height: 500px;
            overflow-y: auto;
            border: 1px solid #ddd;
            padding: 10px;
            background: #fafafa;
        }
        .episode-item {
            padding: 10px;
            margin-bottom: 5px;
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 3px;
            transition: all 0.2s;
        }
        .episode-item:hover {
            background: #f0f6fc;
            border-color: #0073aa;
        }
        .episode-item label {
            display: flex;
            align-items: flex-start;
            cursor: pointer;
        }
        .episode-item input[type="checkbox"] {
            margin-right: 10px;
            margin-top: 3px;
        }
        .podcast-column select {
            width: 100%;
            padding: 8px;
            margin-top: 10px;
            font-size: 14px;
        }
        .mapper-actions {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            display: flex;
            align-items: center;
        }
        #mapper-message {
            margin-left: 15px;
            font-weight: bold;
            font-size: 14px;
        }
        #mapper-message.success {
            color: #46b450;
        }
        #mapper-message.error {
            color: #dc3232;
        }
        .button-large {
            height: auto;
            padding: 10px 20px;
            font-size: 14px;
        }
        </style>
        
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            var isLoading = false;
            
            // Load episodes and suggested term when program is selected
            $('#program-select').on('change', function() {
                var programId = $(this).val();
                
                if (!programId) {
                    $('#mapper-results').hide();
                    return;
                }
                
                if (isLoading) return;
                isLoading = true;
                
                $('#episodes-list').html('<p>Loading episodes...</p>');
                $('#mapper-results').show();
                
                // Get suggested term for this program
                $.ajax({
                    url: podcastMapper.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'get_suggested_term',
                        program_id: programId,
                        nonce: podcastMapper.nonce
                    },
                    success: function(response) {
                        if (response.success && response.data.term_id) {
                            $('#podcast-term-select').val(response.data.term_id);
                            $('#suggested-term-name').text(response.data.term_name);
                            $('#suggested-term-notice').show();
                        } else {
                            $('#podcast-term-select').val('');
                            $('#suggested-term-notice').hide();
                        }
                    }
                });
                
                // Load episodes
                $.ajax({
                    url: podcastMapper.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'get_orphaned_episodes',
                        program_id: programId,
                        nonce: podcastMapper.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#episodes-list').html(response.data.html);
                            $('#mapper-message').text('');
                        } else {
                            $('#episodes-list').html('<p>Error loading episodes.</p>');
                        }
                        isLoading = false;
                    },
                    error: function() {
                        $('#episodes-list').html('<p>Error loading episodes.</p>');
                        isLoading = false;
                    }
                });
            });
            
            // Select all checkbox
            $(document).on('change', '#select-all', function() {
                $('.episode-checkbox').prop('checked', $(this).prop('checked'));
            });
            
            // Unselect all button
            $(document).on('click', '#unselect-all', function() {
                $('.episode-checkbox').prop('checked', false);
                $('#select-all').prop('checked', false);
            });
            
            // Apply taxonomy
            $('#apply-taxonomy').on('click', function() {
                var selectedEpisodes = [];
                $('.episode-checkbox:checked').each(function() {
                    selectedEpisodes.push($(this).val());
                });
                
                var podcastTermId = $('#podcast-term-select').val();
                
                if (selectedEpisodes.length === 0) {
                    $('#mapper-message').removeClass('success').addClass('error').text('Please select at least one episode.');
                    return;
                }
                
                if (!podcastTermId) {
                    $('#mapper-message').removeClass('success').addClass('error').text('Please select a podcast term.');
                    return;
                }
                
                if (isLoading) return;
                isLoading = true;
                
                $('#mapper-message').removeClass('success error').text('Applying taxonomy...');
                $('#apply-taxonomy').prop('disabled', true);
                
                $.ajax({
                    url: podcastMapper.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'apply_podcast_taxonomy',
                        episode_ids: selectedEpisodes,
                        term_id: podcastTermId,
                        nonce: podcastMapper.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#mapper-message').removeClass('error').addClass('success').text(response.data.message);
                            
                            // Remove successfully updated episodes from the list
                            $('.episode-checkbox:checked').closest('.episode-item').fadeOut(300, function() {
                                $(this).remove();
                                
                                // Check if any episodes remain
                                if ($('.episode-item').length === 0) {
                                    $('#episodes-list').html('<p style="color: #46b450; font-weight: bold;">✓ No more orphaned episodes for this program!</p>');
                                    
                                    // Remove this program from the dropdown
                                    $('#program-select option:selected').remove();
                                    $('#program-select').val('');
                                    
                                    // Hide results
                                    setTimeout(function() {
                                        $('#mapper-results').fadeOut();
                                    }, 2000);
                                }
                            });
                            
                            $('#select-all').prop('checked', false);
                        } else {
                            $('#mapper-message').removeClass('success').addClass('error').text(response.data.message || 'Error applying taxonomy.');
                        }
                        isLoading = false;
                        $('#apply-taxonomy').prop('disabled', false);
                    },
                    error: function() {
                        $('#mapper-message').removeClass('success').addClass('error').text('Error applying taxonomy.');
                        isLoading = false;
                        $('#apply-taxonomy').prop('disabled', false);
                    }
                });
            });
        });
        </script>
        
        <?php
    }
    
    /**
     * AJAX: Get suggested podcast term for a program
     */
    public function ajax_get_suggested_term() {
        check_ajax_referer( 'podcast_mapper_nonce', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }
        
        $program_id = isset( $_POST['program_id'] ) ? intval( $_POST['program_id'] ) : 0;
        
        if ( ! $program_id || ! isset( $this->program_podcast_mapping[ $program_id ] ) ) {
            wp_send_json_error();
        }
        
        $term_id = $this->program_podcast_mapping[ $program_id ];
        $term = get_term( $term_id, 'podcasts' );
        
        if ( is_wp_error( $term ) || ! $term ) {
            wp_send_json_error();
        }
        
        wp_send_json_success( array(
            'term_id' => $term_id,
            'term_name' => $term->name
        ) );
    }
    
    /**
     * AJAX: Get orphaned episodes for a program
     */
    public function ajax_get_orphaned_episodes() {
        check_ajax_referer( 'podcast_mapper_nonce', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }
        
        $program_id = isset( $_POST['program_id'] ) ? intval( $_POST['program_id'] ) : 0;
        
        if ( ! $program_id ) {
            wp_send_json_error( array( 'message' => 'Invalid program ID' ) );
        }
        
        // First get all orphaned episodes
        $args = array(
            'post_type'      => 'program-episodes',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'meta_query'     => array(
                array(
                    'key'     => 'enclosure',
                    'value'   => 'blubrry',
                    'compare' => 'LIKE'
                )
            ),
            'tax_query'      => array(
                array(
                    'taxonomy' => 'podcasts',
                    'operator' => 'NOT EXISTS'
                )
            ),
            'orderby' => 'date',
            'order' => 'DESC'
        );
        
        $all_orphaned_episodes = get_posts( $args );
        
        // Filter to only episodes related to the selected program
        $episodes = array();
        foreach ( $all_orphaned_episodes as $episode ) {
            $related_programs = toolset_get_related_posts(
                $episode->ID,
                'program_program-episodes',
                array(
                    'query_by_role' => 'child',
                    'role_to_return' => 'parent',
                    'return' => 'post_id'
                )
            );
            
            if ( ! empty( $related_programs ) && in_array( $program_id, $related_programs ) ) {
                $episodes[] = $episode;
            }
        }
        
        if ( empty( $episodes ) ) {
            wp_send_json_success( array( 'html' => '<p>No orphaned episodes found for this program.</p>' ) );
        }
        
        ob_start();
        
        echo '<p style="margin-bottom: 10px;"><strong>' . count( $episodes ) . ' orphaned episode(s) found</strong></p>';
        
        foreach ( $episodes as $episode ) {
            $publish_date = get_the_date( 'F j, Y', $episode->ID );
            ?>
            <div class="episode-item">
                <label>
                    <input type="checkbox" class="episode-checkbox" value="<?php echo esc_attr( $episode->ID ); ?>">
                    <span>
                        <strong><?php echo esc_html( $episode->post_title ); ?></strong>
                        <br><small style="color: #666;"><?php echo esc_html( $publish_date ); ?> (ID: <?php echo $episode->ID; ?>)</small>
                    </span>
                </label>
            </div>
            <?php
        }
        
        $html = ob_get_clean();
        wp_send_json_success( array( 'html' => $html ) );
    }
    
    /**
     * AJAX: Apply podcast taxonomy to selected episodes
     */
    public function ajax_apply_podcast_taxonomy() {
        check_ajax_referer( 'podcast_mapper_nonce', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }
        
        $episode_ids = isset( $_POST['episode_ids'] ) ? array_map( 'intval', $_POST['episode_ids'] ) : array();
        $term_id = isset( $_POST['term_id'] ) ? intval( $_POST['term_id'] ) : 0;
        
        if ( empty( $episode_ids ) || ! $term_id ) {
            wp_send_json_error( array( 'message' => 'Invalid data provided' ) );
        }
        
        $success_count = 0;
        $error_count = 0;
        
        foreach ( $episode_ids as $episode_id ) {
            $result = wp_set_post_terms( $episode_id, array( $term_id ), 'podcasts', false );
            
            if ( is_wp_error( $result ) ) {
                $error_count++;
            } else {
                $success_count++;
            }
        }
        
        if ( $success_count > 0 ) {
            $message = sprintf( 
                '✓ Successfully updated %d episode(s)!', 
                $success_count 
            );
            
            if ( $error_count > 0 ) {
                $message .= sprintf( ' (%d failed)', $error_count );
            }
            
            wp_send_json_success( array( 'message' => $message ) );
        } else {
            wp_send_json_error( array( 'message' => 'Failed to update episodes.' ) );
        }
    }
}

// Initialize the plugin
new Podcast_Episode_Mapper();
?>