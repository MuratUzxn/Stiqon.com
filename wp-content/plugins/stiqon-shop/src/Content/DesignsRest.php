<?php

namespace Stiqon\Shop\Content;

use WP_Error;
use WP_REST_Posts_Controller;

/**
 * WordPress' interface for designs (/wp-json/wp/v2/stiqon_design), which the
 * editor needs. To visitors it answers as the shop does: WordPress asks it
 * whether a design may be read – for each design of a list, and for each
 * method an address allows – and only a shown one may, or one the visitor
 * may edit. Asked for by its number, a design that is not shown is unknown,
 * not "forbidden", which would say that it exists: Designs::restUnknown()
 * answers that for every route and method of the interface alike.
 */
final class DesignsRest extends WP_REST_Posts_Controller
{
    /**
     * @param  \WP_Post  $post
     */
    public function check_read_permission($post)
    {
        return parent::check_read_permission($post) && (Designs::isShown($post->ID) || current_user_can('edit_post', $post->ID));
    }

    /**
     * A design the visitor may not read, whatever its state, is a number that
     * does not exist – in WordPress' own words. Visitors are pointed at no
     * design before WordPress asks this (Designs::restUnknown()); this is what
     * staff are told who may edit designs, but not this one.
     *
     * @param  \WP_REST_Request  $request
     */
    public function get_item_permissions_check($request)
    {
        $post = $this->get_post($request['id']);

        if (! is_wp_error($post) && ! $this->check_read_permission($post)) {
            return new WP_Error('rest_post_invalid_id', __('Invalid post ID.'), ['status' => 404]);
        }

        return parent::get_item_permissions_check($request);
    }
}
