<?php
//------------------------------------------------------------------------------
//
// Request flow
//
// 1. Security headers and session
// 2. Database (created or upgraded on first run)
// 3. POST verification (same origin and CSRF token)
// 4. Login gate
// 5. Export, actions (then redirect), or the page itself
//
//------------------------------------------------------------------------------
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/actions.php';
require __DIR__ . '/backup.php';
require __DIR__ . '/view.php';

// Never show PHP errors on the page, log them in the private folder instead
// (cPanel would otherwise write an error_log file into the served folder)
ini_set( 'display_errors', '0' );
ini_set( 'log_errors', '1' );
ini_set( 'error_log', SSIT_PRIVATE . '/error.log' );

SendSecurityHeaders();

// A local test install keeps config.test.php next to config.php
// Production never has that file, so it falls back to config.php
$configFile = SSIT_PRIVATE . '/config.test.php';

if( is_file( $configFile ) === false )
{
	$configFile = SSIT_PRIVATE . '/config.php';
}

if( is_file( $configFile ) === false )
{
	ShowFatal( 'config.php is missing. Copy config.example.php to config.php in ssit-private and fill it in.' );
}

$config = require $configFile;

StartSession();

try
{
	$db = OpenDatabase( $config[ 'database' ] );
}
catch( Throwable $e )
{
	// Details go to the error log only, the page gets a generic message
	error_log( 'ssit database: ' . $e->getMessage() );
	ShowFatal( 'The database is not available. Check config.php and the error log.' );
}

$isPost = ( $_SERVER[ 'REQUEST_METHOD' ] === 'POST' );

// Every POST must come from this site and carry this session's token
if( ( $isPost === true ) && ( IsValidPost() === false ) )
{
	http_response_code( 403 );
	ShowFatal( 'This request could not be verified. Reload the page and try again.' );
}

// Actions come from POST, except export, which is a plain download link
if( $isPost === true )
{
	$action = PostText( $_POST, 'action', 32 );
}
elseif( ( $_GET[ 'action' ] ?? '' ) === 'export' )
{
	$action = 'export';
}
else
{
	$action = '';
}

//------------------------------------------------------------------------------
// Login gate
if( IsLoggedIn() === false )
{
	$message = '';
	$newHash = '';

	if( ( $isPost === true ) && ( $action === 'login' ) )
	{
		$message = AttemptLogin( $db, (string) $config[ 'passwordHash' ], PostText( $_POST, 'password', 1024, false ) );
	}
	elseif( ( $isPost === true ) && ( $action === 'makeHash' ) && ( $config[ 'passwordHash' ] === '' ) )
	{
		// First run helper: turns a chosen password into the hash for config.php
		$password = PostText( $_POST, 'password', 1024, false );

		if( mb_strlen( $password ) < 12 )
		{
			$message = 'Use at least 12 characters.';
		}
		else
		{
			$newHash = password_hash( $password, PASSWORD_DEFAULT );
		}
	}

	if( IsLoggedIn() === false )
	{
		ShowLogin( ( $config[ 'passwordHash' ] === '' ), $message, $newHash );
		exit;
	}

	RedirectHome();
}

//------------------------------------------------------------------------------
// Logged in
if( $action === 'export' )
{
	ExportData( $db );
	exit;
}

if( $action === 'logout' )
{
	Logout();
	RedirectHome();
}

if( ( $isPost === true ) && ( $action !== '' ) )
{
	// Each action runs in one transaction, so it either fully happens or not at all
	try
	{
		$db->beginTransaction();

		$error = RunAction( $db, $action, $_POST, $_FILES );

		$db->commit();
	}
	catch( Throwable $e )
	{
		if( $db->inTransaction() === true )
		{
			$db->rollBack();
		}

		error_log( 'ssit action ' . $action . ': ' . $e->getMessage() );

		$error = 'Something went wrong. Nothing was changed.';
	}

	// Post, redirect, get: a reload never repeats an action
	// The error, if any, waits in the session for the next page
	$_SESSION[ 'error' ] = $error;

	RedirectHome();
}

$error = (string) ( $_SESSION[ 'error' ] ?? '' );

unset( $_SESSION[ 'error' ] );

ShowPage( $db, $config, $error );
