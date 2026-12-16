<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerTest\Zed\Merchant\Helper;

use ArrayObject;
use Codeception\Exception\TestRuntimeException;
use Codeception\Module;
use Generated\Shared\DataBuilder\MerchantBuilder;
use Generated\Shared\DataBuilder\MerchantProfileBuilder;
use Generated\Shared\DataBuilder\StoreRelationBuilder;
use Generated\Shared\Transfer\MerchantErrorTransfer;
use Generated\Shared\Transfer\MerchantProfileTransfer;
use Generated\Shared\Transfer\MerchantResponseTransfer;
use Generated\Shared\Transfer\MerchantTransfer;
use Generated\Shared\Transfer\StoreRelationTransfer;
use Generated\Shared\Transfer\StoreTransfer;
use Generated\Shared\Transfer\UrlTransfer;
use Orm\Zed\Merchant\Persistence\SpyMerchantQuery;
use Spryker\Zed\Merchant\MerchantConfig;
use SprykerTest\Shared\Store\Helper\StoreDataHelperTrait;
use SprykerTest\Shared\Testify\Helper\DataCleanupHelperTrait;
use SprykerTest\Shared\Testify\Helper\LocatorHelperTrait;

class MerchantHelper extends Module
{
    use DataCleanupHelperTrait;
    use LocatorHelperTrait;
    use StoreDataHelperTrait;

    /**
     * @var string
     *
     * @see \Spryker\Zed\Merchant\MerchantConfig::STATUS_APPROVED
     */
    public const STATUS_APPROVED = 'approved';

    public function haveMerchant(array $seedData = []): MerchantTransfer
    {
        $merchantTransfer = $this->getMerchantTransfer($seedData);

        $merchantResponseTransfer = $this->getLocator()
            ->merchant()
            ->facade()
            ->createMerchant($merchantTransfer);
        $merchantTransfer = $this->getSavedMerchant($merchantResponseTransfer);

        if (isset($seedData[MerchantTransfer::STATUS])) {
            $merchantTransfer->setStatus($seedData[MerchantTransfer::STATUS]);
        }

        if (isset($seedData[MerchantTransfer::IS_ACTIVE])) {
            $merchantTransfer->setIsActive($seedData[MerchantTransfer::IS_ACTIVE]);
        }

        if (isset($seedData[MerchantTransfer::IS_ACTIVE]) || isset($seedData[MerchantTransfer::STATUS])) {
            $merchantTransfer = $this->getSavedMerchant(
                $this->getLocator()->merchant()->facade()->updateMerchant($merchantTransfer),
            );
        }

        $this->getDataCleanupHelper()->_addCleanup(function () use ($merchantTransfer): void {
            $this->getMerchantQuery()->filterByIdMerchant($merchantTransfer->getIdMerchant())->delete();
        });

        return $merchantTransfer;
    }

    public function haveActiveMerchantWithStore(array $seedData = []): MerchantTransfer
    {
        $seedData = array_merge([
            MerchantTransfer::STATUS => static::STATUS_APPROVED,
            MerchantTransfer::IS_ACTIVE => true,
            MerchantTransfer::STORE_RELATION => $this->getStoreRelationTransfer($seedData[MerchantTransfer::STORE_RELATION] ?? [])->toArray(),
            MerchantTransfer::MERCHANT_PROFILE => $this->buildMerchantProfileTransfer()->toArray(),
        ], $seedData);

        return $this->haveMerchant($seedData);
    }

    public function haveMerchantWithStore(array $seedData = []): MerchantTransfer
    {
        $storeRelationTransfer = $this->getStoreRelationTransfer($seedData);

        return $this->haveMerchant([MerchantTransfer::STORE_RELATION => $storeRelationTransfer->toArray()]);
    }

    /**
     * @param array<string, mixed> $seedData
     */
    public function getStoreRelationTransfer(array $seedData = []): StoreRelationTransfer
    {
        $idStores = $seedData[StoreRelationTransfer::ID_STORES] ?? [];

        if (!$idStores) {
            $idStores[] = $this->getStoreDataHelper()->haveStore([StoreTransfer::NAME => 'DE'])->getIdStoreOrFail();
        }

        return (new StoreRelationBuilder())->seed([
                StoreRelationTransfer::ID_STORES => $idStores,
            ])->build();
    }

    public function assertMerchantNotExists(int $idMerchant): void
    {
        $query = $this->getMerchantQuery()->filterByIdMerchant($idMerchant);
        $this->assertSame(0, $query->count());
    }

    public function createMerchantConfig(): MerchantConfig
    {
        return new MerchantConfig();
    }

    protected function addStoreRelation(MerchantTransfer $merchantTransfer, array $seedData): MerchantTransfer
    {
        $storeRelationTransfer = $this->createStoreRelationTransfer($seedData);
        $merchantTransfer->setStoreRelation($storeRelationTransfer->setIdEntity($merchantTransfer->getIdMerchant()));

        return $merchantTransfer;
    }

    protected function createStoreRelationTransfer(array $seedData): StoreRelationTransfer
    {
        if (isset($seedData[MerchantTransfer::STORE_RELATION])) {
            return (new StoreRelationBuilder())->seed($seedData[MerchantTransfer::STORE_RELATION])->build();
        }

        return (new StoreRelationBuilder())->seed($seedData)->build();
    }

    protected function getMerchantQuery(): SpyMerchantQuery
    {
        return SpyMerchantQuery::create();
    }

    public function getMerchantTransfer(array $seedData = []): MerchantTransfer
    {
        /** @var \Generated\Shared\Transfer\MerchantTransfer $merchantTransfer */
        $merchantTransfer = (new MerchantBuilder($seedData))->build();
        $merchantTransfer->setIdMerchant(null);
        $merchantTransfer = $this->addStoreRelation($merchantTransfer, $seedData);

        if (!isset($seedData[MerchantTransfer::URL_COLLECTION])) {
            $merchantTransfer->setUrlCollection($this->buildUrlCollectionForEveryLocale());
        }

        return $merchantTransfer;
    }

    /**
     * Every merchant validator requires a URL per locale, the same requirement the Back Office form
     * enforces - see {@link \Spryker\Zed\Merchant\Business\Validator\UrlMerchantValidator}.
     *
     * @return \ArrayObject<int, \Generated\Shared\Transfer\UrlTransfer>
     */
    protected function buildUrlCollectionForEveryLocale(): ArrayObject
    {
        $urlCollection = new ArrayObject();

        foreach ($this->getLocator()->locale()->facade()->getLocaleCollection() as $localeTransfer) {
            $urlCollection->append(
                (new UrlTransfer())
                    ->setFkLocale($localeTransfer->getIdLocale())
                    ->setLocaleName($localeTransfer->getLocaleName())
                    ->setUrl('/' . $localeTransfer->getLocaleName() . '/' . uniqid('merchant-')),
            );
        }

        return $urlCollection;
    }

    protected function buildMerchantProfileTransfer(array $seed = []): MerchantProfileTransfer
    {
        return (new MerchantProfileBuilder($seed))->build();
    }

    /**
     * A refused create or update answers with the merchant it was handed, which carries no id. Reading
     * that merchant without looking at the response leaves the next step to fail on a missing
     * "idMerchant" instead of on the validation that refused the merchant, and the errors that say why
     * are lost with the response.
     *
     * @throws \Codeception\Exception\TestRuntimeException
     */
    protected function getSavedMerchant(MerchantResponseTransfer $merchantResponseTransfer): MerchantTransfer
    {
        $merchantTransfer = $merchantResponseTransfer->getMerchant();

        if ($merchantResponseTransfer->getIsSuccess() && $merchantTransfer !== null && $merchantTransfer->getIdMerchant() !== null) {
            return $merchantTransfer;
        }

        throw new TestRuntimeException(sprintf(
            'The merchant facade did not save the merchant "%s": %s',
            $merchantTransfer === null ? '' : (string)$merchantTransfer->getName(),
            $this->describeMerchantErrors($merchantResponseTransfer),
        ));
    }

    protected function describeMerchantErrors(MerchantResponseTransfer $merchantResponseTransfer): string
    {
        $messages = array_map(
            static fn (MerchantErrorTransfer $merchantErrorTransfer): string => (string)$merchantErrorTransfer->getMessage(),
            $merchantResponseTransfer->getErrors()->getArrayCopy(),
        );

        return $messages === [] ? 'the response carries no error' : implode(', ', $messages);
    }
}
