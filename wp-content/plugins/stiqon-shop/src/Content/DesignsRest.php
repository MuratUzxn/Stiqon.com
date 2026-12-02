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
 * not "forbidden", which would say that it exists.
 *
 * DesignsRestGate::byNumber() answers so on every route that takes such a
 * number and would otherwise tell it from one that does not exist: the
 * design's own, by any method, and its autosaves; its pictures and their
 * processing; ?post=… of every list of terms and of the list of comments,
 * also on further pages, whose addresses repeat the visitor's own number
 * (linksAsAsked()); a new comment for it; and a comment of it by its own
 * number. The other routes that take a post's number – of posts, pages,
 * blocks, menus, navigation, revisions, the block renderer, WooCommerce's
 * store – answer for a design's as for one that does not exist by
 * themselves. Lists leave such designs, their pictures and comments out
 * (DesignsRestGate::designList(), searchList(), mediaList(), commentList()).
 *
 * Left open: a picture a shown design took from one that is not shown tells,
 * by the form of its address and by being missing from ?parent=0, that it
 * has a post the visitor does not see – not which (DesignsRestGate::picture()).
 * Staff who may write posts but not edit this design are told only by this
 * controller that it does not exist; its pictures, terms and comments
 * WordPress shows them as it would (README, "Solange ein Design nicht
 * erscheint").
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
     * design before WordPress asks this (DesignsRestGate::byNumber()); this is
     * what staff are told who may edit designs, but not this one.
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
