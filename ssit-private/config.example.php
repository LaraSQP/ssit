<?php
//------------------------------------------------------------------------------
//
// ssit configuration
//
// Copy this file to config.php in the same folder and fill in the values.
// It lives in ssit-private, outside public_html, so it is never served.
//
// A config.test.php next to it is a supported local override, main.php loads it first
// when it exists. Do not upload one to production.
//
//------------------------------------------------------------------------------
return array(
	// Database connection, as set up in cPanel > MySQL Databases
	'database'     => array(
		'host' => 'localhost',
		'name' => 'youruser_ssit',
		'user' => 'youruser_ssit',
		'pass' => 'CHANGE-ME',
	),

	// Hash of the login password, never the password itself
	// Leave it empty, open ssit, and the login page generates the hash to paste here
	'passwordHash' => '',

	// Tasks shown per page
	'tasksPerPage' => 15,
);
