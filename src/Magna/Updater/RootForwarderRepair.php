<?php

declare(strict_types=1);

namespace Magna\Updater;

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Corrects the root forwarder a site was installed with.
 *
 * The .htaccess and web.config at the archive root are written once, by the
 * installing archive, and no update has ever touched them: they are not
 * core-owned, and must not become so, because a swap would take the whole file
 * and the rules a host or an operator added to it. A corrected archive alone
 * would therefore only ever reach fresh installs, so the finalizer of the
 * release that fixes a rule replaces that text in place.
 *
 * Two things have been wrong so far. Every release up to 1.7.2 denied /storage,
 * so a site served from the archive root answered 403 for every public file.
 * Every release up to 1.7.5 forwarded /.well-known/acme-challenge into public/,
 * while hosting panels write the challenge file to the archive root, so the
 * certificate of such a site could not renew.
 *
 * Every archive wrote the replaced text identically, so only the exact original
 * is touched. Anything else — the file absent, the text already corrected,
 * rules the operator rewrote — is left alone, which also makes a repeat run do
 * nothing.
 */
final class RootForwarderRepair
{
    /**
     * Original and corrected text per file, applied in order: the challenge
     * rule is recognised by the deny list as the first correction leaves it.
     *
     * @var array<string, list<array{0: string, 1: string}>>
     */
    private const CORRECTIONS = [
        '.htaccess' => [
            [
                'RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|storage|tests|vendor)(/|$) - [F,L]',
                'RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor)(/|$) - [F,L]',
            ],
            [
                <<<'ORIGINAL'
                    RewriteEngine On

                    # Block direct access to sensitive top-level paths.
                    RewriteRule ^(\.env|\.git|composer\.(json|lock)|artisan) - [F,L]
                    RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor)(/|$) - [F,L]
                ORIGINAL,
                <<<'CORRECTED'
                    RewriteEngine On

                    # Let an ACME client prove this domain. Hosting panels write the challenge
                    # file to .well-known/acme-challenge/ in the document root, which is this
                    # folder; forwarded into public/ it is never found, so validation answers
                    # 404 and the certificate stops renewing. Only a file that exists and is
                    # named like an ACME token is served. Anything else meets the rules below.
                    RewriteCond %{REQUEST_FILENAME} -f
                    RewriteRule ^\.well-known/acme-challenge/[A-Za-z0-9_-]+$ - [L]

                    # Block direct access to sensitive top-level paths.
                    RewriteRule ^(\.env|\.git|composer\.(json|lock)|artisan) - [F,L]
                    RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor)(/|$) - [F,L]
                CORRECTED,
            ],
        ],
        'web.config' => [
            [
                '<match url="^(app|bootstrap|config|database|lang|resources|routes|schemas|src|storage|tests|vendor|\.env|\.git)(/|$)" />',
                '<match url="^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor|\.env|\.git)(/|$)" />',
            ],
            [
                <<<'ORIGINAL'
                            <rules>
                                <rule name="Deny app internals" stopProcessing="true">
                                    <match url="^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor|\.env|\.git)(/|$)" />
                ORIGINAL,
                <<<'CORRECTED'
                            <rules>
                                <!--
                                    The challenge file a certificate client writes to the document
                                    root, which is this folder and not public/. IIS also needs a MIME
                                    type for a file with no extension: Windows ACME clients put a
                                    web.config beside the file for that, so none is declared here,
                                    where a second declaration would break theirs.
                                -->
                                <rule name="Serve ACME challenges" stopProcessing="true">
                                    <match url="^\.well-known/acme-challenge/[A-Za-z0-9_-]+$" />
                                    <conditions>
                                        <add input="{REQUEST_FILENAME}" matchType="IsFile" />
                                    </conditions>
                                    <action type="None" />
                                </rule>
                                <rule name="Deny app internals" stopProcessing="true">
                                    <match url="^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor|\.env|\.git)(/|$)" />
                CORRECTED,
            ],
        ],
    ];

    public function __construct(
        private readonly Filesystem $files,
        private readonly UpdatePaths $paths,
    ) {}

    /**
     * File names by what happened; a file with nothing to correct is in neither.
     *
     * @return array{repaired: list<string>, failed: list<string>}
     */
    public function repair(): array
    {
        $report = ['repaired' => [], 'failed' => []];

        foreach (self::CORRECTIONS as $file => $corrections) {
            $path = $this->paths->base($file);

            if (! is_file($path)) {
                continue;
            }

            try {
                $original = $this->files->readFile($path);
                $contents = $original;

                foreach ($corrections as [$known, $corrected]) {
                    $contents = str_replace($known, $corrected, $contents);
                }

                if ($contents === $original) {
                    continue;
                }

                $this->files->dumpFile($path, $contents);
                $report['repaired'][] = $file;
            } catch (IOException) {
                $report['failed'][] = $file;
            }
        }

        return $report;
    }
}
