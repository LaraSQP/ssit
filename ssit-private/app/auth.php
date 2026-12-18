<?php
//------------------------------------------------------------------------------
//
// Security: headers, session, CSRF and same-origin checks, login and lockout
//
//------------------------------------------------------------------------------

const IDLE_TIMEOUT   = 28800; // 8 hours without a request ends the session
const MAX_FAILURES   = 5;     // failed logins from one IP...
const FAILURE_WINDOW = 900;   // ...within 15 minutes...
const LOCKOUT        = 900;   // ...lock that IP for 15 minutes after the last one

//------------------------------------------------------------------------------
// Headers for every page: no outside scripts, no framing, no sniffing, no caching
function SendSecurityHeaders(): void
{
	header( "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self';"
	 . " form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'" );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: DENY' );
	header( 'Referrer-Policy: same-origin' );
	header( 'Cache-Control: no-store' );
}

//------------------------------------------------------------------------------
// Starts the session with its own name, folder and cookie path
function StartSession(): void
{
	// Own folder, so other sites' session cleanup can't end ours early
	$folder = SSIT_PRIVATE . '/sessions';

	if( is_dir( $folder ) === false )
	{
		mkdir( $folder, 0700 );
	}

	session_save_path( $folder );
	ini_set( 'session.gc_maxlifetime', (string) IDLE_TIMEOUT );
	ini_set( 'session.gc_probability', '1' );
	ini_set( 'session.gc_divisor', '100' );
	ini_set( 'session.use_strict_mode', '1' );
	ini_set( 'session.use_only_cookies', '1' );

	// The cookie only goes to this folder, never to other apps on the domain
	session_name( 'ssit' );
	session_set_cookie_params( array(
		'lifetime' => 0,
		'path'     => AppPath(),
		'secure'   => true,
		'httponly' => true,
		'samesite' => 'Strict',
	) );

	session_start();

	// An idle session starts over, logged out
	if( ( isset( $_SESSION[ 'lastSeen' ] ) === true ) && ( ( time() - $_SESSION[ 'lastSeen' ] ) > IDLE_TIMEOUT ) )
	{
		$_SESSION = array();
		session_regenerate_id( true );
	}

	$_SESSION[ 'lastSeen' ] = time();

	if( isset( $_SESSION[ 'csrf' ] ) === false )
	{
		$_SESSION[ 'csrf' ] = bin2hex( random_bytes( 32 ) );
	}
}

// URL path of the app folder with a trailing slash, such as /ssit/
function AppPath(): string
{
	return rtrim( str_replace( '\\', '/', dirname( $_SERVER[ 'SCRIPT_NAME' ] ) ), '/' ) . '/';
}

//------------------------------------------------------------------------------
// A POST counts only if it comes from this site and carries this session's token
function IsValidPost(): bool
{
	// Browsers send Origin with every POST, and it must be this host
	$origin = $_SERVER[ 'HTTP_ORIGIN' ] ?? '';

	if( ( $origin !== '' ) && ( parse_url( $origin, PHP_URL_HOST ) !== parse_url( 'http://' . ( $_SERVER[ 'HTTP_HOST' ] ?? '' ), PHP_URL_HOST ) ) )
	{
		return false;
	}

	$token = $_POST[ 'csrf' ] ?? '';

	return ( is_string( $token ) === true ) && ( hash_equals( $_SESSION[ 'csrf' ], $token ) === true );
}

function IsLoggedIn(): bool
{
	return ( $_SESSION[ 'loggedIn' ] ?? false ) === true;
}

//------------------------------------------------------------------------------
// Checks the password and returns an error message, or '' when logged in
function AttemptLogin( PDO $db, string $hash, string $password ): string
{
	$ip  = (string) ( $_SERVER[ 'REMOTE_ADDR' ] ?? '' );
	$now = time();

	// Old attempts are of no use
	Execute( $db, 'DELETE FROM loginAttempts WHERE attemptedAt < ?', array( $now - 86400 ) );

	if( IsLockedOut( $db, $ip, $now ) === true )
	{
		return 'Too many failed attempts. Try again in 15 minutes.';
	}

	if( ( $hash !== '' ) && ( password_verify( $password, $hash ) === true ) )
	{
		Execute( $db, 'DELETE FROM loginAttempts WHERE ip = ?', array( $ip ) );

		// New session id and token, so nothing from before the login carries over
		session_regenerate_id( true );

		$_SESSION[ 'loggedIn' ] = true;
		$_SESSION[ 'csrf' ]     = bin2hex( random_bytes( 32 ) );

		return '';
	}

	Execute( $db, 'INSERT INTO loginAttempts (ip, attemptedAt) VALUES (?, ?)', array( $ip, $now ) );

	return ( IsLockedOut( $db, $ip, $now ) === true ) ? 'Too many failed attempts. Try again in 15 minutes.' : 'Wrong password.';
}

// Locked when the last MAX_FAILURES failures fall within FAILURE_WINDOW
// and the latest one is less than LOCKOUT seconds old
function IsLockedOut( PDO $db, string $ip, int $now ): bool
{
	$times = FetchAllRows( $db, 'SELECT attemptedAt FROM loginAttempts WHERE ip = ? ORDER BY attemptedAt DESC LIMIT ' . MAX_FAILURES, array( $ip ) );

	if( count( $times ) < MAX_FAILURES )
	{
		return false;
	}

	$latest = (int) $times[ 0 ][ 'attemptedAt' ];
	$oldest = (int) $times[ MAX_FAILURES - 1 ][ 'attemptedAt' ];

	return ( ( ( $latest - $oldest ) <= FAILURE_WINDOW ) && ( ( $now - $latest ) < LOCKOUT ) );
}

//------------------------------------------------------------------------------
// Ends the session completely
function Logout(): void
{
	$_SESSION = array();

	session_regenerate_id( true );
}

//------------------------------------------------------------------------------
// Sends the browser back to the page with a GET
function RedirectHome(): void
{
	header( 'Location: ' . AppPath(), true, 303 );
	exit;
}
