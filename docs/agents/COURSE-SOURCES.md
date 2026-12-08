# Local course source PDFs

The original course documents are kept outside Git in the project-local reference
directory `docs/resources/`. The directory is intentionally ignored by the root
`.gitignore`; do not force-add the PDFs or publish them.

Required sources:

- `Catalog de proiecte · Web Avansat · Anul 3 - Google Docs.pdf`
- `Lab Setup.pdf`
- `Laborator 1 - De la idee la plan.pdf`
- `Laborator 2 - De la Proiect I la Proiect II.pdf`

The anonymized roster scan may also be present there as `Grafic Decembrie_Anonimizat.pdf`.
It is project data, not one of the four course instructions.

## Reading the PDFs

Run commands from the repository root in WSL. Install Poppler once if its commands
are unavailable:

```bash
sudo apt update
sudo apt install -y poppler-utils
```

Check page counts and extract text while preserving layout (especially useful for
tables):

```bash
pdfinfo "docs/resources/<file>.pdf"
pdftotext -layout "docs/resources/<file>.pdf" -
```

Render a page to inspect diagrams, tables, and visual details that text extraction
may not preserve:

```bash
pdftoppm -f <page> -l <page> -png -r 150 "docs/resources/<file>.pdf" /tmp/p47-course-page
```

If Poppler cannot be installed, PDF.js can extract text and render pages. Install it
outside the repository (for example with
`npm install --prefix /tmp/p47-pdf-tools pdfjs-dist @napi-rs/canvas`), then use
`pdfjs-dist` `getTextContent()` for text and render relevant pages to PNG with
`@napi-rs/canvas`. Do not add these tools or generated extracts to application
dependencies.

## Source recovery record · 2026-12-08

All four required PDFs are currently available in `docs/resources/`. The three
course documents other than Lab Setup were already there. `Lab Setup.pdf` was
recovered from `/mnt/c/Users/elena/Downloads/Lab Setup.pdf` and copied into the
ignored reference directory. The four filenames above were checked and their text
was extracted page by page with PDF.js; relevant P47 and laboratory pages were
also rendered for visual inspection. Temporary extracts and page images were
written under `/tmp/p47-course-pdf-text/` and `/tmp/p47-course-pdf-pages/`.

In a fresh clone or worktree, ignored PDFs may be absent. Copy the four originals
into `docs/resources/` before making claims based on them. If a source is missing,
ask the project owner to restore that exact filename there.
