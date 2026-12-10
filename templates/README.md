# Master Certificate PDF Template Guide

This directory stores the blank master PDF background used by `App\CertificateBuilder` (`setasign/fpdi` + `setasign/fpdf`) to stamp dynamic recipient information and verification QR codes.

## Default Template

- **Filename:** `certificate_base.pdf` (configured via `PDF_TEMPLATE_PATH` in `.env`)
- **Dimensions:** A4 Landscape (`297mm × 210mm`)
- **Reserved dynamic zones (default `.env` coordinates):**
  - **Recipient Full Name:** Centered horizontally at `Y = 98mm` (`28pt`, auto-scaled down if wider than 85% of page width)
  - **Award / Event Title:** Centered horizontally at `Y = 126mm` (`16pt`)
  - **Event / Issue Date:** Centered horizontally at `Y = 146mm` (`12pt`)
  - **Certificate Verification Code:** Bottom-left at `X = 20mm`, `Y = 188mm` (`9pt`)
  - **Verification QR Code:** Bottom-right at `X = 252mm`, `Y = 160mm` (`26mm × 26mm`)

## Replacing `certificate_base.pdf` with a Custom Design

You can design your institutional certificate artwork in **Canva**, **Adobe Illustrator**, **Figma**, **Affinity Designer**, or **InDesign**, leaving blank whitespace where the recipient's name, award title, date, certificate code, and QR code will be stamped.

### Export Requirements (Important for FPDI Free Parser)

The open-source `setasign/fpdi` PDF parser supports **PDF 1.4 and uncompressed cross-reference tables**. PDFs saved as PDF 1.5+ with compressed object streams (common in modern Canva/Illustrator exports) will throw an FPDI parser error unless flattened or converted to PDF 1.4.

1. **Page size:** Export as **A4 Landscape (297mm × 210mm)** (or A4 Portrait — `CertificateBuilder` automatically reads the page dimensions and orientation, then you calibrate coordinates).
2. **Adobe Illustrator / InDesign:** Choose **PDF/X-1a:2001** or **Acrobat 5 (PDF 1.4)** compatibility when exporting.
3. **Canva / Figma:** Export as *PDF Print*, then convert to PDF 1.4 using Ghostscript or `qpdf`:
   ```bash
   # Using Ghostscript (recommended)
   gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH \
      -sOutputFile=templates/certificate_base.pdf exported_design.pdf

   # Or using qpdf
   qpdf --object-streams=disable exported_design.pdf templates/certificate_base.pdf
   ```
4. Replace `templates/certificate_base.pdf` (or point `PDF_TEMPLATE_PATH` in `.env` to your new filename inside `templates/`).
5. Clear any previously cached PDFs in `storage/generated/` so newly requested certificates regenerate against the updated template.

## Calibrating Text & QR Coordinates

1. Sign in to the Admin Portal (`/admin/login.php`).
2. Open **Coordinate Calibrator** (`/admin/calibrate.php`).
3. Enable the **10mm Debug Grid** overlay to visualize exact millimeter coordinates across the PDF canvas.
4. Adjust `Y` positions, font sizes, RGB colors, and QR `X`/`Y`/`Size` until the sample Filipino name (`Ma. Peñalosa Niño-Dela Cruz`), award title, date, certificate code, and QR code align cleanly with your artwork.
5. Click **Copy `.env` Calibration Snippet** and paste the values into your project's `.env` file.
6. Ensure `PDF_DEBUG_GRID=false` in `.env` for production issuance.
