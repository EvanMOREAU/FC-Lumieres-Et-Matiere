<?php

namespace App\Security;

/**
 * Vérification minimale de WebAuthn (clés d'accès), sans dépendance : attestation « none » (la seule demandée),
 * clés ES256 (P-256) et RS256. Les contrôles suivent la recommandation W3C : type, défi, origine, empreinte du domaine,
 * présence de l'utilisateur, signature, compteur.
 */
final class WebAuthn
{
    public const ES256 = -7;
    public const RS256 = -257;

    public static function b64u(string $binaire): string
    {
        return rtrim(strtr(base64_encode($binaire), '+/', '-_'), '=');
    }

    public static function deB64u(string $texte): string
    {
        $b = base64_decode(strtr($texte, '-_', '+/').str_repeat('=', (4 - \strlen($texte) % 4) % 4), true);
        if (false === $b) {
            throw new \InvalidArgumentException('Donnée mal formée.');
        }

        return $b;
    }

    public static function defi(): string
    {
        return self::b64u(random_bytes(32));
    }

    /**
     * Contrôles communs aux deux cérémonies.
     *
     * @return array<string, mixed> le clientData décodé
     */
    private static function verifierClient(string $clientDataJSON, string $type, string $defiAttendu, string $origine): array
    {
        $client = json_decode($clientDataJSON, true);
        if (!\is_array($client) || ($client['type'] ?? null) !== $type) {
            throw new \InvalidArgumentException('Type de requête inattendu.');
        }
        if (!hash_equals($defiAttendu, (string) ($client['challenge'] ?? ''))) {
            throw new \InvalidArgumentException('Défi incorrect : recommencez.');
        }
        if (($client['origin'] ?? null) !== $origine) {
            throw new \InvalidArgumentException('Origine inattendue.');
        }
        if (!empty($client['crossOrigin'])) {
            throw new \InvalidArgumentException('Requête venue d\'un autre site.');
        }

        return $client;
    }

    /**
     * @return array{identifiant:string, clePublique:string, compteur:int, verifie:bool} clé publique en base64 (DER)
     */
    public static function verifierEnregistrement(string $clientDataJSON, string $attestationObject, string $defiAttendu, string $origine, string $rpId): array
    {
        self::verifierClient($clientDataJSON, 'webauthn.create', $defiAttendu, $origine);
        $att = Cbor::decoder($attestationObject);
        if (!\is_array($att) || !isset($att['authData']) || !\is_string($att['authData'])) {
            throw new \InvalidArgumentException('Attestation illisible.');
        }
        $a = $att['authData'];
        if (\strlen($a) < 55 || !hash_equals(hash('sha256', $rpId, true), substr($a, 0, 32))) {
            throw new \InvalidArgumentException('Domaine incorrect.');
        }
        $drapeaux = \ord($a[32]);
        if (!($drapeaux & 0x01) || !($drapeaux & 0x40)) {
            throw new \InvalidArgumentException('Présence de l\'utilisateur non confirmée.');
        }
        $compteur = unpack('N', substr($a, 33, 4))[1];
        $longueur = unpack('n', substr($a, 53, 2))[1];
        $identifiant = substr($a, 55, $longueur);
        if ($longueur < 16 || $longueur > 512 || \strlen($identifiant) !== $longueur) {
            throw new \InvalidArgumentException('Identifiant de clé invalide.');
        }
        $cose = Cbor::decoder(substr($a, 55 + $longueur), $reste);
        if (!\is_array($cose)) {
            throw new \InvalidArgumentException('Clé publique illisible.');
        }

        return [
            'identifiant' => self::b64u($identifiant),
            'clePublique' => base64_encode(self::coseVersSpki($cose)),
            'compteur' => $compteur,
            'verifie' => (bool) ($drapeaux & 0x04),
        ];
    }

    /**
     * @return array{compteur:int, verifie:bool}
     */
    public static function verifierAuthentification(string $clientDataJSON, string $authData, string $signature, string $defiAttendu, string $origine, string $rpId, string $clePubliqueB64, int $compteurConnu): array
    {
        self::verifierClient($clientDataJSON, 'webauthn.get', $defiAttendu, $origine);
        if (\strlen($authData) < 37 || !hash_equals(hash('sha256', $rpId, true), substr($authData, 0, 32))) {
            throw new \InvalidArgumentException('Domaine incorrect.');
        }
        $drapeaux = \ord($authData[32]);
        if (!($drapeaux & 0x01)) {
            throw new \InvalidArgumentException('Présence de l\'utilisateur non confirmée.');
        }
        $compteur = unpack('N', substr($authData, 33, 4))[1];
        // une clé qui compte doit toujours avancer : sinon elle a peut-être été copiée
        if (($compteur > 0 || $compteurConnu > 0) && $compteur <= $compteurConnu) {
            throw new \InvalidArgumentException('Compteur de la clé incohérent.');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split($clePubliqueB64, 64, "\n")."-----END PUBLIC KEY-----\n";
        $message = $authData.hash('sha256', $clientDataJSON, true);
        if (1 !== openssl_verify($message, $signature, $pem, \OPENSSL_ALGO_SHA256)) {
            throw new \InvalidArgumentException('Signature invalide.');
        }

        return ['compteur' => $compteur, 'verifie' => (bool) ($drapeaux & 0x04)];
    }

    /** @param array<int|string, mixed> $cose */
    private static function coseVersSpki(array $cose): string
    {
        $alg = $cose[3] ?? null;
        if (self::ES256 === $alg && 2 === ($cose[1] ?? null) && 1 === ($cose[-1] ?? null)
            && \is_string($cose[-2] ?? null) && \is_string($cose[-3] ?? null) && 32 === \strlen($cose[-2]) && 32 === \strlen($cose[-3])) {
            // préfixe fixe d'une clé publique P-256 non compressée
            return hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').\chr(4).$cose[-2].$cose[-3];
        }
        if (self::RS256 === $alg && 3 === ($cose[1] ?? null) && \is_string($cose[-1] ?? null) && \is_string($cose[-2] ?? null)) {
            $rsa = self::der(0x30, self::derEntier($cose[-1]).self::derEntier($cose[-2]));
            $algo = self::der(0x30, hex2bin('06092a864886f70d0101010500'));

            return self::der(0x30, $algo.self::der(0x03, "\x00".$rsa));
        }
        throw new \InvalidArgumentException('Type de clé non pris en charge.');
    }

    private static function derEntier(string $octets): string
    {
        $octets = ltrim($octets, "\x00");
        if ('' === $octets || \ord($octets[0]) >= 0x80) {
            $octets = "\x00".$octets;
        }

        return self::der(0x02, $octets);
    }

    private static function der(int $etiquette, string $contenu): string
    {
        $n = \strlen($contenu);
        $long = $n < 128 ? \chr($n) : (\chr(0x80 | \strlen(ltrim(pack('N', $n), "\x00"))).ltrim(pack('N', $n), "\x00"));

        return \chr($etiquette).$long.$contenu;
    }
}
