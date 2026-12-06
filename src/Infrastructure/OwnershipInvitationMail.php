<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Directory\Application\InvitationMailer;
use Cms89\Directory\Domain\Entry;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsAlias(InvitationMailer::class)]
final readonly class OwnershipInvitationMail implements InvitationMailer
{
    public function __construct(
        private MailerInterface $mail,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translations,
        #[Autowire('%env(MAILER_FROM)%')] private string $sender,
        #[Autowire('%env(DEFAULT_URI)%')] private string $baseUri,
    ) {
    }

    public function send(Entry $entry, string $address, #[\SensitiveParameter] string $token, string $language): void
    {
        $parts = parse_url($this->baseUri);
        if (false === $parts || !in_array($parts['scheme'] ?? '', ['https', 'http'], true) || !isset($parts['host'])) {
            throw new \LogicException('Configure DEFAULT_URI before sending directory invitations.');
        }
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $url = $origin.$this->urls->generate('directory_owner_invitation', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_PATH);
        $subject = $this->translations->trans('Invitation to manage %entry%', ['%entry%' => $entry->name()], 'directory', $language);
        $body = $this->translations->trans(
            "You are invited to manage %entry% in the directory. Sign in with the address that received this message or create an account from the invitation.\n\n%url%\n\nThe link expires after seven days and can be used once.",
            ['%entry%' => $entry->name(), '%url%' => $url], 'directory', $language,
        );
        $this->mail->send((new Email())->from($this->sender)->to($address)->subject($subject)->text($body));
    }
}
