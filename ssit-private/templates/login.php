<?php
// The login page, or on first run, the page that makes the password hash
// Reads its values from $t, and prints every one through Escape()
?>
<!doctype html>
<html lang="en">

<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />

	<title>ssit - log in</title>

	<link rel="icon" href="assets/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="assets/favicon.png" sizes="32x32" type="image/png" />
	<link rel="stylesheet" href="assets/app.css" />
</head>

<body>
	<div class="login">
		<h2>ssit</h2>

		<?php if ($t['message'] !== '') { ?>
			<!--Message from the last attempt-->
			<h3 class="boldRed"><?= Escape($t['message']) ?></h3>
		<?php } ?>

		<?php if ($t['setup'] === false) { ?>
			<!--Log in-->
			<form method="post" action="index.php">
				<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
				<input type="hidden" name="action" value="login" />
				<!--A fixed user name helps password managers file the entry, the server ignores it-->
				<input
					type="text"
					name="username"
					value="ssit"
					autocomplete="username"
					class="invisible"
					tabindex="-1"
					aria-hidden="true" />
				<p><label for="Password">Password:</label></p>
				<input
					type="password"
					id="Password"
					name="password"
					class="wide"
					autocomplete="current-password"
					autofocus
					required />
				<p><input type="submit" class="buttonWidth" value="Log in" /></p>
			</form>
		<?php } else { ?>
			<!--First run: no password hash in config.php yet-->
			<div>
				<p>
					No password is set yet. Choose one of at least 12 characters, ideally generated
					by a password manager. This page only turns it into a hash for config.php and
					stores nothing.
				</p>
				<form method="post" action="index.php">
					<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
					<input type="hidden" name="action" value="makeHash" />
					<input
						type="text"
						name="username"
						value="ssit"
						autocomplete="username"
						class="invisible"
						tabindex="-1"
						aria-hidden="true" />
					<p><label for="NewPassword">New password:</label></p>
					<input
						type="password"
						id="NewPassword"
						name="password"
						class="wide"
						autocomplete="new-password"
						minlength="12"
						autofocus
						required />
					<p><input type="submit" class="buttonWidth" value="Make hash" /></p>
				</form>
				<?php if ($t['newHash'] !== '') { ?>
					<div>
						<p>Paste this into config.php as passwordHash, then reload this page:</p>
						<input
							type="text"
							class="wide"
							value="<?= Escape($t['newHash']) ?>"
							readonly
							aria-label="Password hash" />
					</div>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
</body>

</html>
