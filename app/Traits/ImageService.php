<?php

namespace App\Traits;

use Illuminate\Support\Facades\File;
use Intervention\Image\Facades\Image;

Trait ImageService
{
    public function storeImage($file,$filePath,$width=800,$height=800) : string
    {
        $path = public_path($filePath);
        if (!file_exists($path) ) {
            mkdir($path, 0777, true);
        }
        // Files land under public/, so a script extension here would be executable.
        $extension = strtolower($file->getClientOriginalExtension());
        $blockedExtensions = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar',
            'shtml', 'htaccess', 'htm', 'html', 'js', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'exe',
        ];
        if (in_array($extension, $blockedExtensions, true)) {
            throw new \InvalidArgumentException(__('validation.mimes', ['attribute' => 'file', 'values' => 'image/document']));
        }
        // Keep the readable name but drop extra dots (e.g. "x.php.jpg") and odd characters.
        $baseName = preg_replace('/[^\p{L}\p{M}\p{N}_\- ]+/u', '_', pathinfo(trim($file->getClientOriginalName()), PATHINFO_FILENAME));
        $fileNameToStore = uniqid().'_'.$baseName.($extension !== '' ? '.'.$extension : '');
        $success = $file->move($path, $fileNameToStore);
        if($success && !in_array($extension,[
            'pdf','doc','docx','ppt','txt','xls','zip',
            'mp3','wav','ogg','m4a','aac','webm'
        ])){
            try {
                Image::make($path."/". $fileNameToStore)->resize($width, $height, function ($constraint) {
                    $constraint->aspectRatio();
                })->save($path.'/Thumb-'.$fileNameToStore);
            } catch (\Throwable $exception) {
                // Not a readable image: do not leave the uploaded file behind in public/.
                File::delete($path.'/'.$fileNameToStore);
                throw $exception;
            }

            $this->removeOriginalImage($filePath,$fileNameToStore);
            return 'Thumb-'.$fileNameToStore;
        }
        return $fileNameToStore;
    }

    public function removeImage($filePath,$fileName)
    {
        if(File::exists(public_path($filePath.$fileName))){
            File::delete(public_path($filePath.$fileName));
        }
    }

    private function removeOriginalImage($filePath,$fileName)
    {
        if(File::exists(public_path($filePath.$fileName))){
            File::delete(public_path($filePath.$fileName));
        }
    }

}
