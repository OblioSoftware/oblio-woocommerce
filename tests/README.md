# Teste automate

Testele rulează pe WordPress-ul local (XAMPP) în care pluginul e activ, împreună cu WooCommerce.

- Fiecare test rulează într-o tranzacție de bază de date care e anulată la final, așa că nu rămân comenzi, produse sau setări modificate.
- Nu se trimite nimic la Oblio: generarea documentului e oprită înainte de apelul API.
- Setările pluginului (email, serie, CUI) sunt setate de teste, nu se folosesc cele din site.

## Prima rulare

```
composer install
```

## Rulare

```
composer test
```

sau, cu lista testelor:

```
vendor/bin/phpunit --testdox
```

Doar un fișier sau un test:

```
vendor/bin/phpunit tests/InvoiceDataTest.php
vendor/bin/phpunit --filter rounding
```

Dacă WordPress nu e cu patru foldere mai sus (`wp-content/plugins/woocommerce-oblio/tests`), setează `WP_ROOT`:

```
WP_ROOT=E:/xampp/htdocs/wordpress vendor/bin/phpunit
```

## Ce acoperă

| Fișier | Ce verifică |
|---|---|
| `InvoiceDataTest.php` | totalul facturii = totalul comenzii; cotele TVA (21%, 11%, prețuri cu/fără TVA, sume mici, cota salvată pe comandă); linia de rotunjire |
| `CardWebhookTest.php` | webhook-ul de plată cu cardul: 404/401, doar comenzile care așteaptă plata sunt finalizate, link-uri doar de la oblio.eu |
| `ProductsFindTest.php` | potrivirea produselor la sincronizarea stocului (SKU, SKU lipsă din tabela de lookup, nume) |
| `RegressionTest.php` | bug-uri reparate, ca să nu reapară |

## Când repari un bug

Adaugă un test care pică înainte de reparație și trece după. `RegressionTest.php` are exemple.
