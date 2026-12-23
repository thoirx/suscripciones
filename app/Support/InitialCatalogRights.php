<?php

namespace App\Support;

final class InitialCatalogRights
{
    public const DESTINATIONS = ['localhost', 'production'];

    private const OWNER_RESTRICTED = 'owner_authorized_restricted';

    private const CC_BY_SA = 'https://creativecommons.org/licenses/by-sa/4.0/';

    private const CREDITED = [
        'filmin' => ['Comunidad Filmin S.L.', 'https://commons.wikimedia.org/wiki/File:Logo_Filmin_2023.png', '9df3fc155f56836d99f851e2260259d802548eed9465d29138e86334d71f5aba'],
        'pcloud' => ['pCloud', 'https://commons.wikimedia.org/wiki/File:PCloud.svg', '0ba8090550446a31ab1ca12467992512a7e59be8fbf996ad0d16ee1e2fa17516'],
    ];

    private const SPECIFIC = [
        'chatgpt' => ['La guía exige permiso separado para los logotipos de ChatGPT.', 'https://openai.com/brand/'],
        'netflix' => ['La guía dispone de un circuito de autorización. El favicon inventariado no acredita un uso autorizado en un gestor de suscripciones.', 'https://brand.netflix.com/en/terms/'],
        'spotify' => ['Las reglas consultadas se dirigen a integraciones con Spotify. El favicon del inventario no viene acompañado de licencia para este catálogo independiente.', 'https://developer.spotify.com/personal/documentation/design'],
        'disney-plus' => ['Los archivos de la sala de prensa tienen un contexto de prensa. No amparan el favicon archivado para un catálogo de terceros.', 'https://press.disneyplus.com/about/logos'],
        'youtube-premium' => ['La guía distingue usos y revisiones de marca. Falta autorización para el SVG de terceros transformado y mostrado como icono de un servicio.', 'https://www.youtube.com/howyoutubeworks/resources/brand-resources/'],
        'youtube-music' => ['La guía de YouTube distingue usos y revisiones de marca. No se acreditó que el favicon tramitado cubra este caso.', 'https://www.youtube.com/howyoutubeworks/resources/brand-resources/'],
        'world-of-warcraft' => ['La licencia del trazado atribuida a Aphax no acredita el permiso de Blizzard para el icono original en este uso.', 'https://www.blizzard.com/en-us/legal/38fd0408-8431-469a-99bc-2cd9eb9462c8/blizzard-entertainment-trademark-usage-guidelines'],
        'prime-video' => ['Commons clasifica el diseño por falta de originalidad. Las condiciones gráficas de Prime Video consultadas dan un permiso acotado a su programa, ajeno a este catálogo.', 'https://videocentral.amazon.com/support/legal/copyrights-and-trademarks?language=en_US'],
        'amazon-music' => ['El favicon no aporta licencia. Las condiciones de Amazon distinguen el uso gráfico de la referencia textual.', 'https://videocentral.amazon.com/support/legal/copyrights-and-trademarks?language=en_US'],
        'bumble' => ['La clasificación de Commons cubre originalidad. Las condiciones de Bumble reservan sus derechos sobre las marcas gráficas y no documentan este uso.', 'https://bumble.com/terms'],
        'el-pais' => ['La clasificación de Commons cubre originalidad. El aviso del titular incluye los logotipos entre los elementos cuyos derechos reserva.', 'https://elpais.com/info/aviso-legal/'],
        'microsoft-copilot' => ['Microsoft exige una licencia expresa para sus iconos de producto.', 'https://www.microsoft.com/en-us/legal/intellectualproperty/trademarks'],
        'microsoft-365' => ['Microsoft exige una licencia expresa para sus iconos de producto.', 'https://www.microsoft.com/en-us/legal/intellectualproperty/trademarks'],
        'onedrive' => ['La ficha de la colección no aporta la licencia gráfica que exige Microsoft.', 'https://www.microsoft.com/en-us/legal/intellectualproperty/trademarks'],
        'apple-tv' => ['Apple exige una licencia expresa para sus símbolos e iconos gráficos.', 'https://www.apple.com/legal/intellectual-property/guidelinesfor3rdparties.html'],
        'apple-music' => ['La guía de Apple exige una licencia expresa para el icono gráfico archivado.', 'https://www.apple.com/legal/intellectual-property/guidelinesfor3rdparties.html'],
        'icloud-plus' => ['El tratamiento de Simple Icons no aporta la licencia gráfica que exige Apple.', 'https://www.apple.com/legal/intellectual-property/guidelinesfor3rdparties.html'],
        'adobe-creative-cloud' => ['La guía de Adobe exige un programa de licencia o autorización equivalente para sus logotipos.', 'https://www.adobe.com/legal/permissions/trademarks.html'],
        'hostinger' => ['La guía restringe los logotipos de terceros a los recursos y usos expresamente autorizados. El favicon no acredita esa autorización.', 'https://www.hostinger.com/in/legal/brand-guidelines-permissions'],
        'ionos' => ['El inventario identifica el favicon del proveedor, sin permiso adjunto para reutilizarlo. Esta intervención no consulta el sitio del hosting.', null],
        'github' => ['El inventario identifica el favicon del proveedor, sin permiso adjunto para reutilizarlo. Esta intervención no accede a GitHub.', null],
        'docker' => ['La guía de Docker distingue menciones textuales de sus logotipos y exige autorización para este recurso gráfico.', 'https://www.docker.com/legal/trademark-guidelines/'],
        'digitalocean' => ['El archivo coloreado de Simple Icons no acredita la autorización ni la variante oficial exigida por DigitalOcean.', 'https://www.digitalocean.com/legal/trademark-usage-guidelines'],
        'google-gemini' => ['La guía distingue el uso informativo y los usos autorizados de los iconos de producto. Falta verificar autorización para la versión coloreada de terceros.', 'https://about.google/brand-resource-center/guidance/'],
        'google-cloud' => ['La guía distingue el uso informativo y los usos autorizados de los iconos de producto. Falta verificar autorización para la versión coloreada de terceros.', 'https://about.google/brand-resource-center/guidance/'],
        'gitlab' => ['Se identificó un manual y un kit oficial. El manifiesto atribuye el PNG a un favicon y no acredita que coincida con una variante autorizada del kit para este caso.', 'https://handbook.gitlab.com/handbook/marketing/brand-experience/trademark-guidelines/'],
        'n8n' => ['La página de prensa remite a sus archivos oficiales. El favicon inventariado no está identificado como archivo de ese kit.', 'https://n8n.io/press/'],
        'aws' => ['La guía concede usos delimitados del sello Powered by AWS. El logo de SVG Logos no es ese sello ni acredita permiso gráfico para esta ficha.', 'https://aws.amazon.com/trademark-guidelines/'],
        'bitwarden' => ['La guía distingue colores y composiciones autorizados para la empresa y Password Manager. Falta cotejar la variante exacta del favicon con el recurso que cubre la guía.', 'https://bitwarden.com/brand/'],
        'cloudflare' => ['La guía permite identificar en texto y exige autorización escrita para usar el logo fuera de los distintivos previstos. El PNG inventariado no es uno de esos distintivos.', 'https://www.cloudflare.com/trademark/'],
        'dropbox' => ['La guía gráfica exige conservar el recurso sin alteraciones. El inventario identifica un favicon redimensionado; falta confirmar la variante oficial y que se mantiene conforme a la guía.', 'https://www.dropbox.com/branding'],
        'figma' => ['La guía permite identificación fiel con los recursos y reglas del Brand Book. Hace falta cotejar el favicon archivado con una variante autorizada y verificar que su transformación es compatible.', 'https://www.figma.com/using-the-figma-brand/'],
        'firebase' => ['La guía publica variantes de producto. Falta cotejar el favicon transformado con el recurso oficial y sus condiciones de composición y alteración.', 'https://firebase.google.com/brand-guidelines/'],
        'hugging-face' => ['El kit ofrece archivos para proyectos. No se ha acreditado que el favicon archivado sea uno de esos archivos ni que la transformación cumpla el uso previsto.', 'https://huggingface.co/brand'],
        'jetbrains' => ['La guía condiciona los recursos y la presentación de marca. Falta identificar el favicon redimensionado como variante autorizada en esa guía.', 'https://www.jetbrains.com/company/brand/'],
        'postman' => ['El titular publica un proceso de aprobación de logos y pide conservar el recurso sin alterar. El SVG de Simple Icons coloreado no acredita esa aprobación.', 'https://www.postman.com/legal/logo-usage/'],
        'vercel' => ['El kit oficial especifica símbolos y composiciones y pide no alterar la marca. Falta acreditar que el favicon transformado cumple el kit y sus condiciones.', 'https://vercel.com/geist/brands'],
    ];

    public static function restrictedApproval(string $slug, string $sha256): array
    {
        return ['destination' => 'production', 'reference' => 'ADR-042 / FIX-0017', 'sha256' => $sha256, 'slug' => $slug];
    }

    public function allowsInstallation(array $decision, string $destination): bool
    {
        return in_array($decision['destinations'][$destination], ['eligible_with_credit', self::OWNER_RESTRICTED], true);
    }

    public function decision(array $mark): array
    {
        $slug = $mark['slug'];
        $metadata = $mark['metadata'];
        $provenance = $metadata['provenance'];
        $provider = $provenance['provider'] ?? null;
        $sha256 = $mark['sha256'];
        $ownerApproval = self::restrictedApproval($slug, $sha256);
        $recorded = (array) ($provenance['owner_authorization'] ?? []);
        ksort($recorded);
        $restricted = ($provenance['input_sha256'] ?? null) === $sha256
            && $recorded === $ownerApproval;
        $authority = $restricted ? ['owner_authorization' => $ownerApproval] : [];
        if (isset(self::CREDITED[$slug]) && $provider === 'wikimedia_commons'
            && ($provenance['terms_url'] ?? null) === self::CC_BY_SA
            && ($provenance['input_sha256'] ?? null) === self::CREDITED[$slug][2]
            && ($mark['sha256'] ?? null) === self::CREDITED[$slug][2]) {
            [$author, $source] = self::CREDITED[$slug];

            return [
                'publish' => true,
                'reason' => 'Ficha del archivo bajo CC BY-SA 4.0. Identificación del servicio junto a su nombre y crédito de la versión adaptada bajo la misma licencia.',
                'evidence' => $source,
                'credit' => ['author' => $author, 'source' => $source, 'license' => self::CC_BY_SA],
                'destinations' => array_fill_keys(self::DESTINATIONS, 'eligible_with_credit'),
            ] + $authority;
        }

        [$reason, $evidence] = self::SPECIFIC[$slug] ?? match ($provider) {
            'website' => [
                'El recurso de origen es un icono servido para identificar la web del proveedor. Su disponibilidad y la transformación documentada no acreditan el permiso gráfico para reutilizar este archivo junto a servicios de terceros.',
                $provenance['publisher_site'] ?? $metadata['source'],
            ],
            'simple_icons' => [
                isset($provenance['terms_url'])
                    ? 'La ficha enlaza una guía o sala de prensa. No se acreditó que el icono de Simple Icons, con color aplicado, sea una variante autorizada para este catálogo.'
                    : 'El SVG de Simple Icons tiene color aplicado. Su licencia de colección no acredita el permiso gráfico individual para este uso.',
                $provenance['terms_url'] ?? 'https://simpleicons.org/',
            ],
            'svg_logos_iconify' => [
                'El PNG deriva de SVG Logos distribuido por Iconify. El CC0 de la colección cubre sus aportaciones. Falta un respaldo para usar el diseño de marca de este archivo en un catálogo de terceros.',
                'https://icon-sets.iconify.design/logos/',
            ],
            default => [
                'La ficha identifica la imagen pero no se pudo acreditar una condición de uso aplicable al PNG de este catálogo.',
                $provenance['source_page'] ?? $metadata['source'],
            ],
        };

        return [
            'publish' => $restricted,
            'reason' => $reason,
            'evidence' => $evidence,
            'destinations' => ['localhost' => 'private_review', 'production' => $restricted ? self::OWNER_RESTRICTED : 'private_review'],
            'alternative' => 'Mostrar el nombre e iniciales de '.$mark['name'].' y conservar el PNG en revisión privada. Aportar permiso para el uso concreto o una variante autorizada en una revisión posterior.',
        ] + $authority;
    }
}
