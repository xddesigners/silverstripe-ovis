<?php

namespace XD\Ovis\Tasks;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use SilverStripe\Assets\FileNameFilter;
use SilverStripe\Core\Environment;
use SilverStripe\Dev\BuildTask;
use SilverStripe\ORM\DataObject;
use SilverStripe\PolyExecution\PolyOutput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Throwable;
use XD\Ovis\Models\PresentationAccessory;
use XD\Ovis\Models\PresentationAccessorySub;
use XD\Ovis\Models\PresentationBed;
use XD\Ovis\Models\PresentationDivision;
use XD\Ovis\Models\PresentationMedia;
use XD\Ovis\Ovis;
use XD\Ovis\Models\Presentation;
use XD\Ovis\Schemas\PresentationSpecificationsAccessory;
use XD\Ovis\Schemas\PresentationSpecificationsBed;
use XD\Ovis\Schemas\PresentationSpecificationsSpecsDivision;
use XD\Ovis\Schemas\SearchResponse;

/**
 * Class Import
 *
 * @author Bram de Leeuw
 * @package XD
 * @subpackage Ovis
 */
class Import extends BuildTask
{
    const NOTICE = 0;
    const SUCCESS = 1;
    const WARN = 2;
    const ERROR = 3;

    protected string $title = 'Import the OVIS data';

    protected static string $description = 'Import the OVIS data';

    private static $use_clean_images = false;

    /**
     * Define the data mapping for the importable object
     * @var array
     */
    private static $data_mapping = [
        'id' => 'OvisID',
        'created' => 'OvisCreated',
        'updated' => 'OvisUpdated',
        'userId' => 'UserID',
        'externalAdId' => 'ExternalAdID',
        'guid' => 'GUID',
        'realm' => 'Realm',
        'locale' => 'Locale',
        'status' => 'Status',
        'mediainfo' => [
            '360' => [
                'url' => 'Media360Link'
            ],
            'pdf' => 'MediaPDFLink',
            '3D' => 'Media3DLink',
            'taGGleVideo' => 'MediaVideoLink'
        ],
        'banners' => [
            'aveko' => [
                'url' => 'BannerAvekoLink'
            ],
            'kampeerkrediet' => [
                'url' => 'BannerKampeerkredietLink'
            ],
            'finanplaza' => [
                'url' => 'BannerFinanplazaLink'
            ]
        ],
        'specifications' => [
            'category' => 'Category',
            'brand' => 'Brand',
            'model' => 'Model',
            'version' => 'Version',
            'titleSuffix' => 'TitleSuffix',
            'licensePlate' => 'LicensePlate',
            'chassisNumber' => 'ChassisNumber',
            'description' => 'Description',
            'memo' => 'Memo',
            'new' => 'New',
            'damaged' => 'Damaged',
            'demo' => 'Demo',
            'classic' => 'Classic',
            'sold' => 'Sold',
            'expected' => 'Expected',
            'stock' => 'Stock',
            'reserved' => 'Reserved',
            'outdated' => 'Outdated',
            'rental' => 'Rental',
            'exRental' => 'ExRental',
            'export' => 'Export',
            'dates' => [
                'constructionYear' => 'ConstructionYear',
                'constructionMonth' => 'ConstructionMonth',
                'modelYear' => 'ModelYear',
                'dateArrival' => 'DateArrival',
                'datePart1a' => 'DatePart1a',
                'datePurchased' => 'DatePurchased'
            ],
            'mediator' => [
                'enabled' => 'MediatorEnabled',
                'name' => 'MediatorName',
                'phoneNumber' => 'MediatorPhoneNumber',
                'email' => 'MediatorEmail',
                'description' => 'MediatorDescription'
            ],
            'weightsMeasures' => [
                'lengthConstruction' => 'LengthConstruction',
                'lengthTotal' => 'LengthTotal',
                'width' => 'Width',
                'height' => 'Height',
                'headroom' => 'Headroom',
                'weightEmpty' => 'WeightEmpty',
                'weightOperational' => 'WeightOperational',
                'weightMaximum' => 'WeightMaximum',
                'capacity' => 'Capacity'
            ],
            'beds' => [
                'numberOfBeds' => 'NumberOfBeds',
                'numberOfSleepingPlaces' => 'NumberOfSleepingPlaces',
                'bedrooms' => 'Bedrooms',
            ],
            'warranty' => [
                'bovag' => 'Bovag',
                'bovagEndDate' => 'BovagEndDate',
                'bovagMonths' => 'BovagMonths',
                'bovagDescription' => 'BovagDescription',
                'factory' => 'Factory',
                'factoryEndDate' => 'FactoryEndDate',
                'factoryMonths' => 'FactoryMonths',
                'factoryMileage' => 'FactoryMileage',
                'factoryDescription' => 'FactoryDescription',
                'miscWarranty' => 'MiscWarranty',
                'miscEndDate' => 'MiscEndDate',
                'miscMonths' => 'MiscMonths',
                'miscMileage' => 'MiscMileage',
                'miscDescription' => 'MiscDescription'
            ],
            'prices' => [
                'price' => 'Price',
                'retail' => 'PriceRetail',
                'display' => 'PriceDisplay',
                'costsRoadworthy' => 'CostsRoadworthy',
                'takeout' => 'PriceTakeout',
                'trade' => 'PriceTrade',
                'export' => 'PriceExport',
                'catalogue' => 'PriceCatalogue',
                'purchase' => 'PricePurchase',
                'valuation' => 'PriceValuation',
                'sold' => 'PriceSold',
                'vat' => 'VAT',
            ],
            'pricesRental' => [
                'price3Hours' => 'RentalPrice3Hours',
                'priceDayPart' => 'RentalPriceDayPart',
                'priceDay' => 'RentalPriceDay',
                'priceWeekend' => 'RentalPriceWeekend',
                'priceWeek' => 'RentalPriceWeek',
                'priceMonth' => 'RentalPriceMonth',
                'deposit' => 'RentalDeposit',
                'noclaim' => 'RentalNoClaim'
            ],
            'specsCamper' => [
                'category' => 'CamperCategory',
                'carBrand' => 'CamperCarBrand',
                'mileage' => 'CamperMileage',
                'euroclass' => 'CamperEuroClass',
                'fuel' => 'CamperFuel',
                'transmission' => 'CamperTransmission',
                'engineHorsePower' => 'CamperEngineHorsePower'
            ],
        ]
    ];

    private $oldManifest = [];
    private $newManifest = [];

    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        // Set the current state of presentations
        $this->oldManifest = Presentation::get()->map('ID', 'OvisID')->toArray();

        // Do the search. Only continue to the destructive cleanup below when the full
        // search completed successfully — a failed or empty OVIS response must NOT be
        // treated as "everything is gone" and wipe all presentations + their media.
        if (!$this->search()) {
            self::log('Search did not complete successfully — skipping cleanup to avoid mass-deletion', self::WARN);
            return Command::SUCCESS;
        }

        // Check what presentations to delete
        $toDeleteItems = array_diff($this->oldManifest, $this->newManifest);
        foreach ($toDeleteItems as $id => $ovisId) {
            DataObject::delete_by_id(Presentation::class, $id);
            self::log("[DELETED] presentation $id", self::NOTICE);
        }

        // clean up
        $presentationIDs = Presentation::get()->columnUnique();
        // Filtering against an empty set throws, and without presentations there is nothing to compare with
        $mediaToDelete = $presentationIDs
            ? PresentationMedia::get()->filter(['PresentationID:not' => $presentationIDs])->limit(5000)
            : null;

        if( $mediaToDelete && $mediaToDelete->exists() ){
            $total =  $mediaToDelete->Count();
            $i = 1;
            /** @var PresentationMedia $media */
            foreach( $mediaToDelete as $media ){
                self::log("[DELETING] media: " . $media->ID . ' ('.$i.'-'.$total . ')' , self::NOTICE );
                // Hard-delete: remove the file, both stages AND the version history.
                // The old flow was deleteFile()+doArchive(), but doArchive() keeps every
                // *_Versions row, so File_Versions / Image_Versions /
                // Ovis_PresentationMedia_Versions grew unbounded on each import.
                $media->purgeCompletely();

                $i++;
            }
        }

        self::log('Finished: no pages left to query', self::SUCCESS);
        return Command::SUCCESS;
    }

    public function search($page = 1)
    {
        try {
            $result = Ovis::search(['itemsPerPage' => 100, 'page' => $page]);
        } catch (GuzzleException $e) {
            self::log($e->getMessage(), self::ERROR);
            self::log('Could not parse the OVIS API', self::ERROR);
            return false;
        } catch (Exception $e) {
            self::log('No search query is set', self::ERROR);
            return false;
        }

        /** @var SearchResponse $contents */
        if (($body = $result->getBody()) && ($contents = json_decode($body->getContents()))) {
            if (!$contents->result) {
                self::log('No search result', self::NOTICE);
                return false;
            }

            $searchResponseDescription = $contents->data;
            foreach ($searchResponseDescription->data as $item) {
                // Register the presentation as seen before importing it: the cleanup deletes what
                // OVIS no longer lists, so a presentation whose import fails must be kept.
                $this->newManifest[] = $item->presentation->id;
                $this->importPresentation($item->presentation);
            }

            if ($searchResponseDescription->totalInSet === $searchResponseDescription->itemsPerPage) {
                // Propagate the outcome of the remaining pages
                return $this->search(($page + 1));
            }

            // Reached the last page successfully
            return true;
        }

        // Unparseable response — treat as a failure so the cleanup does not run
        return false;
    }

    /**
     * Import the presentation object
     *
     * @param \XD\Ovis\Schemas\Presentation $presentation
     * @return Presentation|null
     */
    public function importPresentation($presentation)
    {

        try {
            // Do not store a new presentation yet: a failing import would leave an empty record
            $importObj = Presentation::findOrMake($presentation->id, false);
            $isNew = !$importObj->isInDB();
            $dataMapping = self::config()->get('data_mapping');

            // Set the object data
            self::loop_map($dataMapping, $importObj, $presentation);

            // The relations below need an ID
            if ($isNew) {
                try {
                    $importObj->write();
                } catch (Throwable $e) {
                    // Stored, but a hook failed after that: continue, so the photos are still
                    // imported. The write below runs the hook again and reports it.
                    if (!$importObj->isInDB()) {
                        throw $e;
                    }
                }
            }

            // Import the images
            if (($images = $presentation->mediainfo->images ?? null) && is_array($images)) {
                $importedImages = [];
                $isFirst = true;
                if( self::config()->get('use_clean_images') ) {
                    $isFirst = false;
                }
                foreach ($images as $image) {
                    $media = self::importMedia($image, $importObj, $isFirst);
                    $importedImages[] = $media->Name;
                    $isFirst = false;
                }

                // Check if there is old media to delete
                $toDeleteMedia = $importObj->Media()->exclude(['Name' => $importedImages]);
                $toDeleteMedia->removeAll();
            }

            // Beds
            if (($beds = $presentation->specifications->beds->bedSpecifications ?? null) && is_array($beds)) {
                foreach ($beds as $bed) {
                    self::importBed($bed, $importObj);
                }
            }

            // Lay-out divisions
            if (
                ($specs = $presentation->specifications->specsCaravan ?? null) &&
                ($divisions = $specs->division ?? null) &&
                is_array($divisions)
            ) {
                foreach ($divisions as $division) {
                    self::importDivision($division, $importObj);
                }
            }

            // Accessories
            if (($accessories = $presentation->specifications->accessories ?? null) && is_array($accessories)) {
                foreach ($accessories as $accessory) {
                    self::importAccessories($accessory, $importObj);
                }
            }

            // Forced for a new presentation, so write hooks also run with the relations in place
            $importObj->write(false, false, $isNew);
            self::log("[Presentation][{$importObj->ID}] Created presentation {$importObj->getTitle()}", self::SUCCESS);
            return $importObj;
        } catch (Throwable $e) {
            // Includes PHP Errors (e.g. from an extension hook), so one broken presentation
            // does not abort the import of all others.
            self::log(
                "[Presentation][OVIS {$presentation->id}] Import failed, " . get_class($e) . ": {$e->getMessage()}"
                . " ({$e->getFile()}:{$e->getLine()})",
                self::ERROR
            );
        }

        return null;
    }

    /**
     * Loop the given data map and possible sub maps
     *
     * @param array $map
     * @param Presentation $object
     * @param \XD\Ovis\Schemas\Presentation $data
     */
    private static function loop_map($map, &$object, $data)
    {
        foreach ($map as $from => $to) {
            if (is_array($to)) {
                // Optional nested groups (e.g. specsCamper, pricesRental) are absent on
                // presentations they don't apply to; only recurse when the group is actually
                // present as an object, otherwise $data->{$from} warns "Undefined property".
                if (isset($data->{$from}) && is_object($data->{$from})) {
                    self::loop_map($to, $object, $data->{$from});
                }
            } elseif (isset($data->{$from})) {
                $value = $data->{$from};
                if (is_object($value)) {
                    self::log("Unconfigured value {$from}", self::ERROR);
                }
                if(is_string($value) || is_int($value) || is_bool($value) ){
                    $object->{$to} = self::cast_value($object, $to, $value);
                }
            }
        }
    }

    /**
     * Cast a feed value to the type of the database field. Silverstripe 6 validates field types on write, so for
     * example a boolean false from the feed can no longer be stored as an empty string in an Int field.
     *
     * @param Presentation $object
     * @param string $field
     * @param string|int|bool $value
     * @return string|int|null
     */
    private static function cast_value($object, $field, $value)
    {
        $spec = (string) DataObject::getSchema()->fieldSpec($object, $field);

        if (stripos($spec, 'Int') === 0 || stripos($spec, 'Boolean') === 0) {
            return (int) $value;
        }

        $value = (string) $value;
        if (stripos($spec, 'DBDatetime') === 0 && trim($value) === '') {
            return null;
        }

        if (preg_match('/^Varchar(?:\((\d+)\))?/i', $spec, $matches)) {
            $value = mb_substr($value, 0, (int) ($matches[1] ?? 255));
        }

        return $value;
    }

    /**
     * Import and attach media files
     *
     * @param $image
     * @param Presentation $presentation
     * @param bool $getlabel
     * @return PresentationMedia
     */
    private static function importMedia($image, Presentation $presentation, $getlabel = false)
    {
        if ($getlabel && !self::config()->get('use_clean_images')) {
            // first image imported with labels included
            $url = $image->traditional->original->default->url;
        } else {
            // always import clean images without labels
            $url = $image->traditional->original->clean->url;
        }

        self::log('Parse: ' . $url, self::NOTICE);
        $urlInfo = parse_url($url);
        $urlPath = $urlInfo['path'];
        $exploded = array_filter(explode('/', $urlPath));
        $fileName = array_shift($exploded);
        $fileParts = explode('.', $fileName);
        $fileId = $fileParts[0];
        $fileExt = $fileParts[1];
        // Include the unique label parts in the url, so we can bust image caches
        $fileName = FileNameFilter::create()->filter(implode('-', array_merge([$fileId], $exploded)));

        $slug = $presentation->Slug ?: $presentation->ID;
        $folderPath = PresentationMedia::FOLDER . '/' . $slug;

        $hash = sha1($fileName);
        $fileName = "$hash.$fileExt";

        self::log('Store: ' . $fileName, self::NOTICE);

        /** @var PresentationMedia $media */
        // Match on the hash: the asset store can rename a file to "<hash>-v2.jpg"
        $media = $presentation->Media()->filter('Name:StartsWith', $hash)->first();
        $changed = false;

        if ($media && !$media->exists()) {
            // The record is there, but the file is gone from the asset store
            try {
                $media->downloadImageTo($url, $fileName, $folderPath);
                $changed = true;
                self::log("[PresentationMedia][Restored] {$fileName}", self::SUCCESS);
            } catch (GuzzleException | Exception $e) {
                self::log("[PresentationMedia][Download] {$e->getMessage()}", self::ERROR);
            }
        }

        if (!$media) {
            $media = PresentationMedia::create();

            try {
                $media->downloadImageTo($url, $fileName, $folderPath);
                $media->generateThumbnails();
            } catch (GuzzleException $e) {
                self::log("[PresentationMedia][Download] {$e->getMessage()}", self::ERROR);
            } catch (Exception $e) {
                self::log("[PresentationMedia][Download] {$e->getMessage()}", self::ERROR);
            }

            $media->Title = $presentation->getTitle();
            $media->Default = $image->default;
            $media->Sort = $image->order;

            try {
                $media->write();
                $presentation->Media()->add($media);
                $changed = true;
                self::log("[PresentationMedia][Created] {$media->getTitle()}", self::SUCCESS);
            } catch (Exception $e) {
                self::log($e->getMessage(), self::ERROR);
            }
        } else {
            $media->Title = $presentation->getTitle();
            $media->Default = $image->default;
            $media->Sort = $image->order;

            // CHANGE_VALUE: ignore type-only changes (e.g. Default true vs stored 1),
            // otherwise every import writes a new version for every image.
            if ($media->isChanged(null, DataObject::CHANGE_VALUE)) {
                try {
                    $media->write();
                    $changed = true;
                    self::log("[PresentationMedia][Updated] {$media->getTitle()}", self::SUCCESS);
                } catch (Exception $e) {
                    self::log($e->getMessage(), self::ERROR);
                }
            }
        }

        // Only (re)publish when something actually changed or the record isn't live
        // yet. Publishing on every run created a fresh set of *_Versions rows per image
        // per import — the main source of the versioned-table bloat.
        if ($media->exists() && ($changed || !$media->isPublished())) {
            $media->publishSingle();
        }

        return $media;
    }

    /**
     * Import the Bed
     *
     * @param PresentationSpecificationsBed $bed
     * @param Presentation $presentation
     */
    private static function importBed($bed, &$presentation)
    {
        try {
            $bed = PresentationBed::findOrMake($bed);
            $presentation->Beds()->add($bed);
            self::log("[PresentationBed][{$bed->ID}] {$bed->getTitle()}", self::SUCCESS);
        } catch (Exception $e) {
            self::log($e->getMessage(), self::ERROR);
        }
    }

    /**
     * Import the Division
     *
     * @param PresentationSpecificationsSpecsDivision $division
     * @param Presentation $presentation
     */
    private static function importDivision($division, &$presentation)
    {
        try {
            $division = PresentationDivision::findOrMake($division);
            $presentation->Divisions()->add($division);
            self::log("[PresentationDivision][{$division->ID}] {$division->getTitle()}", self::SUCCESS);
        } catch (Exception $e) {
            self::log($e->getMessage(), self::ERROR);
        }
    }

    /**
     * Import the accessories
     *
     * @param PresentationSpecificationsAccessory $accessory
     * @param Presentation $presentation
     */
    private static function importAccessories($accessory, &$presentation)
    {
        $filter = [
            'Category' => $accessory->category,
            'Description' => $accessory->description
        ];

        try {
            if (!$accessoryObj = $presentation->Accessories()->filter($filter)->first()) {
                $accessoryObj = PresentationAccessory::create($filter);
                $presentation->Accessories()->add($accessoryObj);
                self::log("[PresentationAccessory][{$accessoryObj->ID}] {$accessoryObj->getTitle()}", self::SUCCESS);
            }

            if (is_array($accessory->sub) && !empty($accessory->sub)) {
                foreach ($accessory->sub as $sub) {
                    try {
                        $sub = PresentationAccessorySub::findOrMake($sub);
                        $accessoryObj->Sub()->add($sub);
                        self::log("[PresentationAccessorySub][{$sub->ID}] {$sub->getTitle()}", self::SUCCESS);
                    } catch (Exception $e) {
                        self::log($e->getMessage(), self::ERROR);
                    }
                }
            }

        } catch (Exception $e) {
            self::log($e->getMessage(), self::ERROR);
        }
    }

    /**
     * Log messages to the console or cron log
     *
     * @param $message
     * @param $code
     */
    protected static function log($message, $code)
    {
        switch ($code) {
            case self::ERROR:
                echo "[ ERROR ] {$message}\n";
                break;
            case self::WARN:
                echo "[WARNING] {$message}\n";
                break;
            case self::SUCCESS:
                echo "[SUCCESS] {$message}\n";
                break;
            case self::NOTICE:
            default:
                echo "[NOTICE ] {$message}\n";
                break;
        }
    }
}
