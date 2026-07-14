# LIREAUTOUR passkey setup

1. Make sure `https://admin.lireautour.ru` works over HTTPS.
2. Open `https://admin.lireautour.ru/auth/setup.php`.
3. Enter the setup password: `lireautour`.
4. Enter a device name and press **Register passkey**.
5. Open `https://admin.lireautour.ru/login.php` and press **Continue with passkey**.

That is the entire setup. There are no deadlines, generated hashes, or registration windows.

To change the constant password, copy `auth/config.local.example.php` to `auth/config.local.php` and edit:

```php
'setup_password' => 'your-new-password',
```

Keep the existing `data/passkeys.sqlite*` files when updating the website; they contain the registered passkeys.
