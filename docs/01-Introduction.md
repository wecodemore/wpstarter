---
title: Introduction
nav_order: 1
---

# Introduction
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## What is this?

**WP Starter** is a [Composer plugin](https://getcomposer.org/doc/articles/plugins.md) that simplifies the setup of a WordPress website that uses Composer to manage all its *dependencies*.

"Dependencies" refers to generic PHP libraries, WordPress plugins, themes, and WordPress core itself.



## How it works

WP Starter is a Composer plugin, which means that it can "listen" to Composer events and perform custom operations. Composer plugins extend Composer similarly to how WordPress plugins extend WordPress.

WP Starter listens to "install" and "update" Composer events to perform a series of tasks that prepare the project to be a fully working WordPress site.

A standard `composer.json` file that requires both a WordPress core package and WP Starter, like the following:

```json
{
    "name": "some-author/some-project",
    "require": {
        "roots/wordpress": ">=7.1",
        "wecodemore/wpstarter": "^4"
    }
}
```

followed by `composer install` is **everything** required to have a complete Composer-based WordPress website installation.

The snippet above uses the unofficial WordPress package maintained by [Roots](https://roots.io/), which at the time of writing is the most popular WordPress core package on [packagist.org](https://packagist.org/packages/roots/wordpress), with many millions of downloads ([![Roots WordPress Total Downloads](https://img.shields.io/packagist/dt/roots/wordpress.svg?color=9FC65D&labelColor=3C3D46&style=flat-square)](https://packagist.org/packages/roots/wordpress)).

Of course, this is the bare minimum. WP Starter is quite powerful and flexible, and the rest of the documentation describes how to configure it and make the most of it.



## Why does it exist?

Composer is the de-facto standard dependency management tool for PHP. **WordPress has no official support for Composer**, so creating a website project with dependencies entirely managed by Composer requires some effort and "bootstrap" work.

The main goal of WP Starter is to simplify this process.

A secondary goal is to provide a means to **configure WordPress by using [environment variables](https://en.wikipedia.org/wiki/Environment_variable)** instead of PHP constants.

The reason is that, in a professional development context, it is common to have different environments for the same project, e.g., "development", "staging", and "production".

The standard "WordPress way" of configuring via PHP constants makes environment-aware configuration more complex than it needs to be. Many other projects (not only PHP) have adopted environment variables to solve this issue. In fact, using environment variables is one of the principles of the [Twelve-Factor App](https://12factor.net/), a collection of modern practices for web applications.



## Requirements

- PHP 8.2+
- Composer 2.10+


------

**Next:** [Environment Variables](02-Environment-Variables.md)

---

- ***Introduction***
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)

