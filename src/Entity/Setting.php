<?php

namespace App\Entity;

use App\Entity\Media;
use Doctrine\ORM\Mapping as ORM;
use App\Repository\SettingRepository;

/**
 * Entité de configuration globale du site (nom, description, contact, réseaux sociaux, logo, TVA, etc.).
 * Il n'existe qu'un seul enregistrement en base.
 */
#[ORM\Entity(repositoryClass: SettingRepository::class)]
class Setting
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $website_name = null;

    #[ORM\Column(length: 255)]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    private ?string $currency = null;

    #[ORM\Column(nullable: true)]
    private ?int $taxe_rate = null;

    #[ORM\Column(length: 255)]
    private ?string $street = null;

    #[ORM\Column(length: 255)]
    private ?string $city = null;

    #[ORM\Column(length: 255)]
    private ?string $code_postal = null;

    #[ORM\Column(length: 255)]
    private ?string $state = null;

    #[ORM\Column(length: 255)]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $emailNoReply = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $facebookLink = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $instaLink = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $youtubeLink = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $copyright = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $copyrightUrl = null;

    #[ORM\Column(nullable: true)]
    private ?int $freeShippingThresholdCents = null;

    /**
     * Informations du micro-entrepreneur pour les factures.
     */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ownerName = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $siret = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $legalMentions = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $faviconFilename = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $heroVideoFilename = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $heroPosterFilename = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $heroTitle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $heroButtonText = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $heroButtonUrl = null;

    /**
     * Image du haut de l'accueil (page d'admin « Haut de l'accueil ») : clé aléatoire qui nomme
     * les variantes WebP paysage (accueil-{clé}-{largeur}.webp), changée à chaque envoi.
     * Null : pas d'image, l'accueil garde son haut de page sans image.
     */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $homeHeroImageKey = null;

    /** Dimensions de la plus grande variante paysage, d'où se déduisent celles des autres. */
    #[ORM\Column(nullable: true)]
    private ?int $homeHeroImageWidth = null;

    #[ORM\Column(nullable: true)]
    private ?int $homeHeroImageHeight = null;

    /** Clé des variantes portrait (accueil-portrait-{clé}-{largeur}.webp), 1080 × 1920 et 720 × 1280. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $homeHeroPortraitKey = null;

    /** Vrai si le portrait vient d'une image envoyée à part, faux s'il est recadré depuis le paysage. */
    #[ORM\Column(options: ['default' => false])]
    private bool $homeHeroPortraitCustom = false;

    #[ORM\OneToOne(mappedBy: 'setting', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?Media $logoMedia = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWebsiteName(): ?string
    {
        return $this->website_name;
    }

    public function setWebsiteName(string $website_name): static
    {
        $this->website_name = $website_name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getTaxeRate(): ?int
    {
        return $this->taxe_rate;
    }

    public function setTaxeRate(?int $taxe_rate): static
    {
        $this->taxe_rate = $taxe_rate;

        return $this;
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function setStreet(string $street): static
    {
        $this->street = $street;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getCodePostal(): ?string
    {
        return $this->code_postal;
    }

    public function setCodePostal(string $code_postal): static
    {
        $this->code_postal = $code_postal;

        return $this;
    }

    public function getState(): ?string
    {
        return $this->state;
    }

    public function setState(string $state): static
    {
        $this->state = $state;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getEmailNoReply(): ?string
    {
        return $this->emailNoReply;
    }

    public function setEmailNoReply(?string $emailNoReply): static
    {
        $this->emailNoReply = $emailNoReply;

        return $this;
    }

    public function getFacebookLink(): ?string
    {
        return $this->facebookLink;
    }

    public function setFacebookLink(?string $facebookLink): static
    {
        $this->facebookLink = $facebookLink;

        return $this;
    }

    public function getInstaLink(): ?string
    {
        return $this->instaLink;
    }

    public function setInstaLink(?string $instaLink): static
    {
        $this->instaLink = $instaLink;

        return $this;
    }

    public function getYoutubeLink(): ?string
    {
        return $this->youtubeLink;
    }

    public function setYoutubeLink(?string $youtubeLink): static
    {
        $this->youtubeLink = $youtubeLink;

        return $this;
    }

    public function getCopyright(): ?string
    {
        return $this->copyright;
    }

    public function setCopyright(?string $copyright): static
    {
        $this->copyright = $copyright;

        return $this;
    }

    public function getCopyrightUrl(): ?string
    {
        return $this->copyrightUrl;
    }

    public function setCopyrightUrl(?string $copyrightUrl): static
    {
        $this->copyrightUrl = $copyrightUrl;

        return $this;
    }

    public function getFreeShippingThresholdCents(): ?int
    {
        return $this->freeShippingThresholdCents;
    }

    public function setFreeShippingThresholdCents(?int $value): static
    {
        $this->freeShippingThresholdCents = $value;
        return $this;
    }

    public function getLogoMedia(): ?Media
    {
        return $this->logoMedia;
    }

    public function setLogoMedia(?Media $media): static
    {
        $this->logoMedia = $media;

        if ($media !== null && $media->getSetting() !== $this) {
            $media->setSetting($this);
        }

        return $this;
    }

    public function getOwnerName(): ?string
    {
        return $this->ownerName;
    }

    public function setOwnerName(?string $ownerName): static
    {
        $this->ownerName = $ownerName;
        return $this;
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    public function setSiret(?string $siret): static
    {
        $this->siret = $siret;
        return $this;
    }

    public function getLegalMentions(): ?string
    {
        return $this->legalMentions;
    }

    public function setLegalMentions(?string $legalMentions): static
    {
        $this->legalMentions = $legalMentions;
        return $this;
    }

    public function getLogoAlt(): ?string
    {
        return $this->logoMedia?->getAlt();
    }

    public function setLogoAlt(?string $alt): static
    {
        if ($this->logoMedia === null) {
            $this->setLogoMedia(new Media());
        }

        $this->logoMedia->setAlt($alt);

        return $this;
    }

    public function getFaviconFilename(): ?string
    {
        return $this->faviconFilename;
    }

    public function setFaviconFilename(?string $faviconFilename): static
    {
        $this->faviconFilename = $faviconFilename;
        return $this;
    }

    public function getHeroVideoFilename(): ?string
    {
        return $this->heroVideoFilename;
    }

    public function setHeroVideoFilename(?string $heroVideoFilename): static
    {
        $this->heroVideoFilename = $heroVideoFilename;
        return $this;
    }

    public function getHeroPosterFilename(): ?string
    {
        return $this->heroPosterFilename;
    }

    public function setHeroPosterFilename(?string $heroPosterFilename): static
    {
        $this->heroPosterFilename = $heroPosterFilename;
        return $this;
    }

    public function getHeroTitle(): ?string
    {
        return $this->heroTitle;
    }

    public function setHeroTitle(?string $heroTitle): static
    {
        $this->heroTitle = $heroTitle;
        return $this;
    }

    public function getHeroButtonText(): ?string
    {
        return $this->heroButtonText;
    }

    public function setHeroButtonText(?string $heroButtonText): static
    {
        $this->heroButtonText = $heroButtonText;
        return $this;
    }

    public function getHeroButtonUrl(): ?string
    {
        return $this->heroButtonUrl;
    }

    public function setHeroButtonUrl(?string $heroButtonUrl): static
    {
        $this->heroButtonUrl = $heroButtonUrl;
        return $this;
    }

    public function getHomeHeroImageKey(): ?string
    {
        return $this->homeHeroImageKey;
    }

    public function getHomeHeroImageWidth(): ?int
    {
        return $this->homeHeroImageWidth;
    }

    public function getHomeHeroImageHeight(): ?int
    {
        return $this->homeHeroImageHeight;
    }

    public function getHomeHeroPortraitKey(): ?string
    {
        return $this->homeHeroPortraitKey;
    }

    public function isHomeHeroPortraitCustom(): bool
    {
        return $this->homeHeroPortraitCustom;
    }

    public function hasHomeHeroImage(): bool
    {
        return $this->homeHeroImageKey !== null && $this->homeHeroPortraitKey !== null;
    }

    /** Nouvelle image paysage, avec son portrait (recadré ou envoyé à part). */
    public function replaceHomeHeroImage(string $key, int $width, int $height, string $portraitKey, bool $portraitCustom): static
    {
        $this->homeHeroImageKey = $key;
        $this->homeHeroImageWidth = $width;
        $this->homeHeroImageHeight = $height;

        return $this->replaceHomeHeroPortrait($portraitKey, $portraitCustom);
    }

    /** Nouveau portrait seul, l'image paysage restant la même. */
    public function replaceHomeHeroPortrait(string $portraitKey, bool $portraitCustom): static
    {
        $this->homeHeroPortraitKey = $portraitKey;
        $this->homeHeroPortraitCustom = $portraitCustom;

        return $this;
    }

    public function removeHomeHeroImage(): static
    {
        $this->homeHeroImageKey = null;
        $this->homeHeroImageWidth = null;
        $this->homeHeroImageHeight = null;
        $this->homeHeroPortraitKey = null;
        $this->homeHeroPortraitCustom = false;

        return $this;
    }
}
