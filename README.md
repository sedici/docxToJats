# docxToJats

PHP library and command-line tool that converts DOCX files to [JATS XML](https://jats.nlm.nih.gov/). It accepts files from Microsoft Word, LibreOffice Writer and Google Docs.

This is the SEDICI fork of [Vitaliy-1/docxToJats](https://github.com/Vitaliy-1/docxToJats). It adds reference parsing, equations, notes, block quotes, epigraphs, alternative text and tracked changes.

To convert files inside OJS, install [docxConverter](https://github.com/sedici/docxConverter), which includes this library.

## Requirements

PHP 8.2 or later with the `zip`, `dom`, `json` and `curl` extensions. The Composer autoloader is included in the repository.

`curl` is used to look up references in [OpenAlex](https://openalex.org/). Without a connection, references are built only from their text.

## Installation

```bash
git clone --recurse-submodules -b migrate-to-3-5 https://github.com/sedici/docxToJats.git
```

## Usage

Convert one file. Its images are saved in the folder of the output file:

```bash
php docxtojats.php samples/input/msword_zotero.docx output/article.xml
```

Convert every DOCX of a folder:

```bash
php docxtojats.php samples/input/ output/
```

From PHP:

```php
require 'vendor/autoload.php';

$docx = new docx2jats\DOCXArchive('article.docx');
$jats = new docx2jats\jats\Document($docx);
$jats->getJatsFile('output/article.xml');
$docx->getMediaFiles('output/');
```

The article metadata (`front`) is left almost empty, because a DOCX does not identify it. docxConverter and XMLMetadataBuilder take it from OJS.

See the [supported content](https://github.com/sedici/docxConverter#supported-content) and [how to prepare a DOCX](https://github.com/sedici/docxConverter/blob/migrate-to-3-5/docs/preparing-docx.md).

## Development

```bash
php tests/run.php            # all the cases
php tests/run.php formulas   # one file of tests/cases
```

| Path | Contents |
|---|---|
| `src/docx2jats/objectModel/` | Reads the DOCX into objects |
| `src/docx2jats/jats/` | Writes those objects as JATS XML |
| `src/docx2jats/OmmlToTex.php` | Converts Word equations to TeX |
| `citation-parser-ojs/` | Submodule that parses plain-text references |

## Part of SUMARC

[SUMARC](https://portalderevistas.unlp.edu.ar/sumarc) is the set of OJS plugins that [PREBI-SEDICI](https://prebi-sedici.unlp.edu.ar/) (Universidad Nacional de La Plata) uses to publish articles from a single JATS XML file. In OJS 3.5 that file is the JATS XML of the publication, and every plugin reads or writes it.

This library is the conversion library of [docxConverter](https://github.com/sedici/docxConverter).

| Plugin | Role |
|---|---|
| [docxConverter](https://github.com/sedici/docxConverter) | Converts the DOCX of a submission to JATS XML |
| [texture](https://github.com/sedici/texture) | Edits the JATS XML in the browser |
| [XMLMetadataBuilder](https://github.com/sedici/XMLMetadataBuilder) | Writes the OJS metadata into the JATS XML |
| [JATSParserPlugin](https://github.com/sedici/JATSParserPlugin) | Produces the HTML, PDF and EPUB versions |
| scieloAdapter | Exports packages for SciELO (repository not public) |

## Support

This repository has no issue tracker. Report problems in [docxConverter](https://github.com/sedici/docxConverter/issues).

## Credits and license

Created by Vitaliy Bezsheiko. This fork is maintained by PREBI-SEDICI, Universidad Nacional de La Plata.

Distributed under the GNU GPL v3. See [LICENSE](LICENSE).
