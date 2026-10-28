<?php

namespace App\Entity;

use App\Repository\FichierRepository;
use App\Service\Taille;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FichierRepository::class)]
class Fichier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Nom affiché à l'utilisateur (ex : rapport.pdf)
    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    // Taille en octets
    #[ORM\Column]
    private ?int $taille = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateUpload = null;

    // Nom du fichier sur le disque (unique, généré à l'upload)
    #[ORM\Column(length: 255)]
    private ?string $cheminStockage = null;

    #[ORM\ManyToOne(inversedBy: 'fichiers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Folder $folder = null;

    public function __construct()
    {
        $this->dateUpload = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getTaille(): ?int
    {
        return $this->taille;
    }

    public function setTaille(int $taille): static
    {
        $this->taille = $taille;

        return $this;
    }

    public function getDateUpload(): ?\DateTimeImmutable
    {
        return $this->dateUpload;
    }

    public function setDateUpload(\DateTimeImmutable $dateUpload): static
    {
        $this->dateUpload = $dateUpload;

        return $this;
    }

    public function getCheminStockage(): ?string
    {
        return $this->cheminStockage;
    }

    public function setCheminStockage(string $cheminStockage): static
    {
        $this->cheminStockage = $cheminStockage;

        return $this;
    }

    public function getFolder(): ?Folder
    {
        return $this->folder;
    }

    public function setFolder(?Folder $folder): static
    {
        $this->folder = $folder;

        return $this;
    }

    /**
     * Taille lisible (ex : 1,2 Mo) pour l'affichage.
     */
    public function getTailleLisible(): string
    {
        return Taille::lisible((int) $this->taille);
    }
}