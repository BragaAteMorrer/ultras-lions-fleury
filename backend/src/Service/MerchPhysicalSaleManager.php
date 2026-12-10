<?php

namespace App\Service;

use App\Entity\Merch;
use App\Entity\MerchOrder;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class MerchPhysicalSaleManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MerchStockManager $stockManager,
    ) {
    }

    public function recordSale(
        Merch $merch,
        string $size,
        int $quantity,
        string $paymentMethod,
        bool $useMemberPrice = false,
        ?string $sumupReference = null,
        ?string $note = null,
        ?User $confirmedBy = null,
        ?\DateTimeInterface $createdAt = null,
        ?float $unitPrice = null,
    ): MerchOrder {
        if ($quantity < 1 || !in_array($paymentMethod, ['sumup_pos', 'sumup_import', 'sumup', 'cash', 'free'], true)) {
            throw new \LogicException('Quantité ou moyen de paiement invalide.');
        }
        $reference = trim((string) $sumupReference);
        if ($paymentMethod === 'sumup_import' && $reference === '') {
            throw new \LogicException('Référence de transaction obligatoire pour un import.');
        }
        $effectiveUnitPrice = $paymentMethod === 'free' ? 0.0 : ($unitPrice ?? $merch->getPriceForUser($useMemberPrice));
        if (!is_finite($effectiveUnitPrice) || $effectiveUnitPrice < 0) {
            throw new \LogicException('Prix de vente invalide.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $stock = $merch->getStockForSize($size);
            if ($stock === null) {
                throw new \LogicException('Stock introuvable pour cette taille.');
            }
            // Serialize physical sales and web checkout updates of this stock row.
            $this->entityManager->lock($stock, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($stock);
            if ($reference !== '' && in_array($paymentMethod, ['sumup', 'sumup_pos', 'sumup_import'], true)) {
                $alreadyRecorded = $connection->fetchOne(
                    "SELECT COUNT(*) FROM merch_order
                     WHERE merch_id = :merch AND size = :size AND sumup_reference = :reference
                       AND payment_method IN ('sumup', 'sumup_pos', 'sumup_import')",
                    ['merch' => $merch->getId(), 'size' => $size, 'reference' => $reference]
                );
                if ((int) $alreadyRecorded > 0) {
                    throw new \LogicException('Cette transaction et cette variante sont déjà enregistrées : vérifier avant tout nouvel import.');
                }
            }
            $this->stockManager->decreaseStock($merch, $size, $quantity);

            $order = new MerchOrder();
            $now = $createdAt === null ? new \DateTime() : \DateTime::createFromInterface($createdAt);

            $order->setMerch($merch)
                ->setSize($size)
                ->setQuantity($quantity)
                ->setUnitPrice($effectiveUnitPrice)
                ->setTotalPrice(round($effectiveUnitPrice * $quantity, 2))
                ->setPaymentMethod($paymentMethod)
                ->setSumupReference(trim((string) $sumupReference) !== '' ? trim((string) $sumupReference) : null)
                ->setNote(trim((string) $note) !== '' ? trim((string) $note) : null)
                ->setCreatedAt($now)
                ->setConfirmedAt($now)
                ->setConfirmedBy($confirmedBy)
                ->setExecuted(true);

            $this->entityManager->persist($order);
            $this->entityManager->flush();
            $connection->commit();

            return $order;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }
}
