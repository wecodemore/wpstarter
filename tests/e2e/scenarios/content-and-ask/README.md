A project with content from multiple sources, and every setting that can be "ask" set to "ask".
Composer is not interactive here, so each question gets its default answer:

- Dropins come from a package, a local file, and a URL
- One of the package's dropins, `blog-deleted.php`, exists already and must not be overwritten
  because of `"prevent-overwrite"` includes it via a glob pattern
- Plugins, themes, etc. in development are in `./dev`, and they are copied instead of symlinked
- A package with a regular plugin is installed as MU plugin via "installer-paths"
- The full WordPress package is used, so there are default themes
- Env vars are in the actual environment (`environment.env`), and there is no env file
- The project is a Git repository with no `.gitignore`

We test:

- What the default answer to each "ask" setting does.
- .env.example is created from the default template, with random salts.
- Which dropins are published, from where, and if they are copied or symlinked.
- Development content and MU plugins are published, and WordPress loads them.