<?php
//------------------------------------------------------------------------------
//
// ssit, a minimalist single-seater issue tracker
//
// This is the only PHP file in the served folder. Config, code, templates and
// the template engine live in ssit-private, outside public_html, so none of
// them can ever be downloaded, even if PHP handling breaks.
//
//------------------------------------------------------------------------------

// Private folder: two levels up from public_html/ssit, then ssit-private
// Change this one line if the private folder lives somewhere else
define( 'SSIT_PRIVATE', dirname( __DIR__, 2 ) . '/ssit-private' );

require SSIT_PRIVATE . '/app/main.php';
