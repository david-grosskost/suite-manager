<?php

namespace App\Support\Clients;

use LogicException;

/**
 * A client's deploy key: an Ed25519 pair made with sodium. The public key is
 * a one-line « ssh-ed25519 <base64> », without comment (as authorize-key.yml
 * wants it); the private key is in the OpenSSH format ssh reads
 * (openssh-key-v1, not encrypted), only to be sealed for GitHub at once:
 * never stored, logged or written to disk.
 */
final class DeployKeyPair
{
    private const string TYPE = 'ssh-ed25519';

    /**
     * The label of the private key's armor, between « -----BEGIN » and
     * « ----- ». Built, not written out: secret scanners take the whole armor
     * for a leaked key.
     */
    public const string LABEL = 'OPENSSH '.'PRIVATE KEY';

    private function __construct(
        private readonly string $publicKey,
        #[\SensitiveParameter] private ?string $secretKey,
    ) {}

    public static function generate(): self
    {
        $pair = sodium_crypto_sign_keypair();
        $key = new self(sodium_crypto_sign_publickey($pair), sodium_crypto_sign_secretkey($pair));
        sodium_memzero($pair);

        return $key;
    }

    /**
     * « ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI… », one line, no comment.
     */
    public function publicKey(): string
    {
        return self::TYPE.' '.base64_encode($this->publicBlob());
    }

    /**
     * The private key file, in the armor ssh reads (see LABEL).
     */
    public function privateKey(string $comment = ''): string
    {
        if ($this->secretKey === null) {
            throw new LogicException('The private key was forgotten.');
        }

        // The same random number twice: ssh checks it after decryption.
        $check = random_bytes(4);
        $private = $check.$check
            .self::string(self::TYPE)
            .self::string($this->publicKey)
            .self::string($this->secretKey)
            .self::string($comment);

        // Padded with 1, 2, 3… to the block size (8 without encryption).
        for ($i = 1; strlen($private) % 8 !== 0; $i++) {
            $private .= chr($i);
        }

        $blob = "openssh-key-v1\0"
            .self::string('none')
            .self::string('none')
            .self::string('')
            .pack('N', 1)
            .self::string($this->publicBlob())
            .self::string($private);

        $text = '-----BEGIN '.self::LABEL."-----\n"
            .chunk_split(base64_encode($blob), 70, "\n")
            .'-----END '.self::LABEL."-----\n";

        sodium_memzero($private);
        sodium_memzero($blob);

        return $text;
    }

    /**
     * Forgets the private key.
     */
    public function forget(): void
    {
        sodium_memzero($this->secretKey);
    }

    private function publicBlob(): string
    {
        return self::string(self::TYPE).self::string($this->publicKey);
    }

    /**
     * An SSH string: its length on 4 bytes, then its bytes.
     */
    private static function string(string $value): string
    {
        return pack('N', strlen($value)).$value;
    }
}
