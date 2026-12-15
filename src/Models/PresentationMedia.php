<?php

namespace XD\Ovis\Models;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use SilverStripe\AssetAdmin\Controller\AssetAdmin;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Folder;
use SilverStripe\Assets\Image;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\ClassInfo;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Security;
use SilverStripe\Versioned\Versioned;
use XD\Ovis\Ovis;

/**
 * Class PresentationMedia
 *
 * @author Bram de Leeuw
 * @package XD\Ovis\Models
 *
 * @property string OriginalURL
 * @property boolean Default
 * @property int Sort
 *
 * @method Presentation Presentation
 */
class PresentationMedia extends Image
{
    /** Asset folder the import stores all photos in, one subfolder per presentation */
    const FOLDER = 'ovismedia';

    private static $table_name = 'Ovis_PresentationMedia';

    private static $singular_name = 'Media';

    private static $plural_name = 'Media';

    private static $db = [
        'Default' => 'Boolean',
        'Sort' => 'Int'
    ];

    private static $default_sort = 'Sort ASC';

    private static $has_one = array(
        'Presentation' => Presentation::class
    );

    private static $summary_fields = [
        'CMSThumbnail' => 'Thumbnail',
        'Name',
        'Title',
        'Default.Nice' => 'Default'
    ];


    /**
     * Download the image
     *
     * @param string $imageSource
     * @param string $fileName
     * @param Folder $folder
     * @throws Exception
     * @throws GuzzleException
     */
    public function downloadImageTo($imageSource, $fileName, $folderPath)
    {
        // remove webp
        $imageSource = str_replace('/webp', '', $imageSource);
        
        $client = Ovis::mediaClient();
        $request = $client->request('GET', $imageSource);
        $stream = $request->getBody();
        $folder = Folder::find_or_make($folderPath);
        $streamTo = Controller::join_links([$folderPath, $fileName]);

        if ($stream->isReadable()) {
            $this->ParentID = $folder->ID;
            $this->OwnerID = ($user = Security::getCurrentUser()) ? $user->ID : 0;
            $this->setFromStream($stream->detach(), $streamTo);
            $this->write();
            $this->generateThumbnails();
            $this->publishSingle();
        } else {
            throw new Exception("Error while downloading file: $imageSource");
        }
    }

    /**
     * Generate thumbnails for use in the CMS
     */
    public function generateThumbnails()
    {
        $assetAdmin = AssetAdmin::singleton();
        $this->FitMax(
            $assetAdmin->config()->get('thumbnail_width'),
            $assetAdmin->config()->get('thumbnail_height')
        );
        $this->FitMax(
            UploadField::config()->uninherited('thumbnail_width'),
            UploadField::config()->uninherited('thumbnail_height')
        );
    }

    /**
     * Fully remove this media item: the physical file, both stage records AND the
     * version history. The regular deleteFile()+doArchive() flow keeps every
     * *_Versions row, which made File_Versions / Image_Versions /
     * Ovis_PresentationMedia_Versions grow unbounded on each import.
     */
    public function purgeCompletely()
    {
        // A presentation that was removed and imported again stores its photos on the same path. Then the file
        // belongs to the new record, so only remove the database rows. Archiving would delete the file as well.
        $filename = $this->FileFilename;
        if ($filename && File::get()->filter('FileFilename', $filename)->exclude('ID', $this->ID)->exists()) {
            $this->purgeRows(['', '_' . Versioned::LIVE, '_Versions']);

            return;
        }

        $this->deleteFile();

        if ($this->hasExtension(Versioned::class)) {
            // Removes the Live + Draft (Stage) records ...
            $this->doArchive();
            // ... then drop the version history doArchive() leaves behind.
            $this->purgeRows(['_Versions']);
        } else {
            $this->delete();
        }
    }

    /**
     * Delete the rows of this record across the whole table ancestry (Ovis_PresentationMedia, Image, File)
     *
     * @param string[] $suffixes table suffixes: '' for draft, '_Live' and '_Versions'
     */
    protected function purgeRows(array $suffixes)
    {
        if (!$id = (int) $this->ID) {
            return;
        }

        $tableList = array_map('strtolower', DB::table_list());
        $schema = DataObject::getSchema();
        foreach (ClassInfo::ancestry($this, true) as $class) {
            foreach ($suffixes as $suffix) {
                $table = $schema->tableName($class) . $suffix;
                $column = $suffix === '_Versions' ? 'RecordID' : 'ID';
                if (in_array(strtolower($table), $tableList, true)) {
                    DB::prepared_query("DELETE FROM \"{$table}\" WHERE \"{$column}\" = ?", [$id]);
                }
            }
        }
    }
}
