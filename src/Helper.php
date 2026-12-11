<?php

namespace Tualo\Office\ExtJSCompiler;

use DOMDocument;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\ExtJSCompiler\FileHelper;
use Tualo\Office\ExtJSCompiler\AppJson;
use Tualo\Office\SystemFiles\SystemFile;

class Helper
{

    public static function getBuildPath(string $client): string
    {

        return implode('/', [
            App::get('basePath'),
            'ext-build',
            $client,
            'build',
            'production',
            'Tualo'
        ]);
    }

    public static function getCachePath(?string $client = null): string
    {
        $config = App::get('configuration');
        if (!isset($config['ext-compiler'])) throw new \Exception("ext-compiler section not defined");
        // $compiler_config = $config['ext-compiler'];
        return implode('/', [
            App::get('basePath'),
            'ext-cache',
            self::getCurrentClient($client)
        ]);
    }

    public static function extract(string $client)
    {
        $doc = new DOMDocument();

        // $doc->loadHTMLFile(Helper::getCachePath($client).'/index.html');
        $filename = Helper::getBuildPath($client) . '/build/production/Tualo' . '/index.html';
        if (!file_exists($filename)) {
            throw new \Exception("Compiled index.html not found: " . Helper::getBuildPath($client) . '/build/production/Tualo' . '/index.html');
        }
        $doc->loadHTMLFile($filename);
        // echo Helper::getBuildPath($client).'/build/production/Tualo'.'/index.html'."*\n"."\n";
        // echo file_get_contents(Helper::getBuildPath($client).'/build/production/Tualo'.'/index.html')."*\n"."\n"."\n";
        // echo Helper::getCachePath().'/index.html'; exit();
        $elements = $doc->getElementsByTagName('script');
        $index = 0;
        if (!is_null($elements)) {
            // print_r($elements); exit();
            foreach ($elements as $element) {
                if ($index == 0) {
                    $tk = App::configuration('ext-compiler', 'sencha_compiler_toolkit', 'classic');
                    if ($tk != '') $element->textContent = str_replace('Ext.manifest = profile;', 'Ext.manifest = "' . $tk . '";', $element->textContent);
                    file_put_contents(Helper::getCachePath($client) . '/ext_start.js', $element->textContent);
                    //echo $element->textContent."*\n"."\n";
                } else if ($index == 1) {
                    //echo $element->textContent."*\n"."\n";
                    if (trim($element->textContent) != '') {
                        file_put_contents(Helper::getCachePath($client) . '/bootstrap.js', $element->textContent);
                    } else {
                        file_put_contents(
                            Helper::getCachePath($client) . '/bootstrap.js',
                            file_get_contents(Helper::getBuildPath($client) . '/build/temp/production/Tualo/slicer-temp/bootstrap.js')
                        );
                    }
                }
                $index++;
            }
        }
    }

    public static function getCurrentClient(?string $client = null): string
    {
        if ($client !== null && $client !== '') {
            return $client;
        }

        if (($_SESSION['tualoapplication']['loggedIn'] ?? false) !== true) {
            return 'default';
        }

        $client = $_SESSION['tualoapplication']['client'] ?? null;
        if (!is_string($client) || $client === '' || in_array($client, ['.', '..'], true) || strpbrk($client, "/\\\0") !== false) {
            throw new \UnexpectedValueException('Invalid client in authenticated session');
        }

        return $client;
    }


    public static function getFiles()
    {
        $files = [];
        $classes = get_declared_classes();
        foreach ($classes as $cls) {
            $class = new \ReflectionClass($cls);
            if ($class->implementsInterface('Tualo\Office\ExtJSCompiler\ICompiler')) {
                $files = array_merge($files, $cls::getFiles());
            }
        }
        //$files=array_merge($files,self::getOldFashioned());
        return $files;
    }

    public static function cmp_tualo_file_sort($a, $b)
    {
        if ($a['prio'] == $b['prio']) return 0;
        return ($a['prio'] < $b['prio']) ? -1 : 1;
    }

    public static function getOldFashioned()
    {
        try {
            $allfiles = [];
            $localindex = 0;
            foreach (glob(dirname(__DIR__, 4) . '/cmp/*/compile.json') as $filename) {
                $list = json_decode(file_get_contents($filename), true);
                if (!is_array($list)) continue;
                $l = [];
                $min_prio = '999999';
                foreach ($list as $entry) {
                    if (is_array($entry)) {
                        $l[] = [
                            'file' => dirname($filename) . '/' . $entry[0],
                            'subpath' => dirname($entry[0]),
                            'prio' => sprintf('%06d', intval($entry[1])) . sprintf('%06d', $localindex++)
                        ];
                    } else {
                        $l[] = [
                            'file' => dirname($filename) . '/' . $entry,
                            'subpath' => dirname($entry),
                            'prio' => sprintf('%06d', 99999) . sprintf('%06d', $localindex++)
                        ];
                    }
                    $min_prio = min($min_prio, $l[count($l) - 1]['prio']);
                }

                $allfiles[] = [
                    'toolkit' => 'classic',
                    'modul' => basename((dirname($filename))),
                    'files' => $l,
                    'prio' => $min_prio
                ];
            }

            usort($allfiles, 'Tualo\Office\ExtJSCompiler\Helper::cmp_tualo_file_sort');
        } catch (\Exception $e) {
        }
        return $allfiles;
    }

    public static function copySource($from, $to): array
    {
        $copiedFiles = [];
        if (!is_dir($to)) {
            mkdir($to, 0777, true);
        }
        $files = [];
        // ext is the SDK symlink with tens of thousands of files that are never copied
        FileHelper::listFiles($from, $files, '', ['ext']);

        $knownDirs = [];
        foreach ($files as $file) {
            $subpath = $file['subpath'] === '' ? '' : '/' . $file['subpath'];
            $dir = $to . $subpath;
            if (!isset($knownDirs[$dir])) {
                if (!is_dir($dir)) {
                    mkdir($dir, 0777, true);
                }
                $knownDirs[$dir] = true;
            }

            if (FileHelper::syncFile($file['file'], $dir . '/' . basename($file['file']))) {
                $copiedFiles[] = $subpath . '/' . basename($file['file']);
            }
        }
        return $copiedFiles;
    }

    public static function rglob(string $patterns, $flags = GLOB_NOSORT): array
    {
        $result = glob($patterns, $flags);
        foreach ($result as $item) {
            if (is_dir($item)) {
                array_push($result, ...self::rglob($item . '/*', $flags));
            }
        }

        return $result;
    }

    public static function copy($client = 'default'): array
    {

        if (App::configuration('ext-compiler', 'sencha_compiler_command', '') == '') throw new \Exception("sencha_compiler_command not defined");
        if (App::configuration('ext-compiler', 'sencha_compiler_sdk', '') == '') throw new \Exception("sencha_compiler_sdk not defined");

        $sencha_compiler_source = App::configuration('ext-compiler', 'sencha_compiler_source', false);
        if (!$sencha_compiler_source) {
            $sencha_compiler_source = dirname(__DIR__, 1) . '/compiler_source/Tualo';
        }

        $copiedFiles = self::copySource($sencha_compiler_source, self::getBuildPath($client));
        if (file_exists(self::getBuildPath($client) . '/ext')) {
            unlink(self::getBuildPath($client) . '/ext');
        }
        if (!file_exists(self::getBuildPath($client) . '/ext')) {
            symlink(App::configuration('ext-compiler', 'sencha_compiler_sdk', '') . '', self::getBuildPath($client) . '/ext');
        }

        $append_modules = [];
        $files = self::getFiles();



        $oldFiles = self::rglob(self::getBuildPath($client) . '/classic/*', GLOB_NOSORT);
        $oldFiles = array_merge($oldFiles, self::rglob(self::getBuildPath($client) . '/modern/*', GLOB_NOSORT));
        $oldFiles = array_merge($oldFiles, self::rglob(self::getBuildPath($client) . '/both/*', GLOB_NOSORT));


        $newFiles = [];

        $toolkits = ['classic', 'modern', ''];
        foreach ($toolkits as $toolkit) {
            $path = implode('/', [
                self::getBuildPath($client),
                (($toolkit == '') ? 'both' : $toolkit),
                'src',
                'system'
            ]);
            if (!file_exists($path)) {
                mkdir($path, 0777, true);
            }

            // FileHelper::delTree($path);
            foreach ($files as $fileItem) {

                if (isset($fileItem['toolkit']) && ($fileItem['toolkit'] == $toolkit)) {
                    if (!in_array($toolkit == '' ? 'both' : $toolkit, $append_modules)) $append_modules[] = $toolkit == '' ? 'both' : $toolkit;

                    if (!file_exists($path . '/' . $fileItem['modul'])) {
                        mkdir($path . '/' . $fileItem['modul'], 0777, true);
                    }
                    foreach ($fileItem['files'] as $filelistitem) {
                        if (!isset($filelistitem['file'])) {
                            print_r($fileItem);
                            exit();
                        }
                        if (file_exists($filelistitem['file'])) {
                            if ($filelistitem['subpath'] != '') $filelistitem['subpath'] = '/' . $filelistitem['subpath'];
                            if (!file_exists($path . '/' . $fileItem['modul'] . '/' . $filelistitem['subpath'])) {
                                mkdir($path . '/' . $fileItem['modul'] . $filelistitem['subpath'], 0777, true);
                            }

                            $target = $path . '/' . $fileItem['modul'] . $filelistitem['subpath'] . '/' . basename($filelistitem['file']);
                            $newFiles[] = $target;

                            if (FileHelper::syncFile($filelistitem['file'], $target)) {
                                $copiedFiles[] = $fileItem['modul'] . $filelistitem['subpath'] . '/' . basename($filelistitem['file']);
                            }
                        }
                    }
                }
            }
        }

        $addRequires = App::configuration('ext-compiler', 'requires', false);
        if ($addRequires !== false) {
            $list = explode(',', $addRequires);
            foreach ($list as $item) {
                AppJson::appendElement('requires', trim($item));
            }
        }

        if ((isset($_REQUEST['debug'])) && ($_REQUEST['debug'] == 1)) {
            AppJson::set('debug', [
                "hooks" => [
                    '*' => true
                ]
            ]);
        }

        AppJson::append('classpath', $append_modules);
        // echo json_encode(AppJson::get(),JSON_PRETTY_PRINT); exit();

        if (App::configuration('ext-compiler', 'sencha_compiler_toolkit', false) !== false) {
            if (strpos(App::configuration('ext-compiler', 'sencha_compiler_toolkit'), 'modern') === false) {
                AppJson::removeBuild('modern');
            }
            if (strpos(App::configuration('ext-compiler', 'sencha_compiler_toolkit'), 'classic') === false) {
                AppJson::removeBuild('classic');
            }
        }

        file_put_contents(implode('/', [
            self::getBuildPath($client),
            'app.json'
        ]), json_encode(AppJson::get(), JSON_PRETTY_PRINT));

        $diff = (array_diff($oldFiles, $newFiles));
        foreach ($diff as $diffitem) {
            if (!is_dir($diffitem)) {
                unlink($diffitem);
            }
        }
        return [$copiedFiles, $append_modules];
    }

    public static function compile(?string $client = null)
    {
        $client = self::getCurrentClient($client);
        if (App::configuration('ext-compiler', 'tualojs', 0) == 1) return self::compileTualo($client);
        return self::compileSencha($client);
    }

    public static function compileTualo($client = 'default')
    {
        $return_code = 0;
        $result = [];
        $data = [];

        list($copiedfiles, $append_modules) = self::copy($client);
        App::result('buildPath',  self::getBuildPath($client));
        App::result('cachePath',  self::getCachePath($client));

        $params = [
            App::configuration('ext-compiler', 'use_tualo_compiler', '/usr/local/bin/tualojs'),
            'build',
            '-toolkit',
            'classic',
            '-mode',
            'production',
            '-source-map',
            '-include-extjs',
            '-app',
            escapeshellarg(self::getBuildPath($client)),
            '-out',
            escapeshellarg(self::getCachePath($client)),
            '-minify',
            '-json'
        ];
        $error_file = tempnam(sys_get_temp_dir(), 'extjscmplr-');
        if ($error_file === false) throw new \RuntimeException('Could not create temporary compiler error log');

        try {

            $res = exec(implode(' ', $params) . ' 2> ' . escapeshellarg($error_file), $result, $return_code);
            $error_output = file_get_contents($error_file);
            if ($error_output === false) throw new \RuntimeException('Could not read temporary compiler error log');
            $error_output = trim($error_output);
        } finally {
            unlink($error_file);
        }

        if ($return_code !== 0) {
            App::logger('Compiler')->error('tualojs exited with code ' . $return_code . ': ' . $error_output, ['return_code' => $return_code, 'error_output' => $error_output]);
        } elseif ($error_output !== '') {
            App::logger('Compiler')->warning($error_output);
        }

        if ($return_code === 0) {
            $data = json_decode(implode("\n", $result), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                App::logger('Compiler')->error('Failed to decode compiler JSON output: ' . json_last_error_msg(), ['json_last_error' => json_last_error()]);
            }
        }
        return [
            'res' => $res,
            'return_code' => $return_code,
            'result' => '',
            'data' => ($data),
            // 'copied_files' => ($copiedfiles),
            // 'append_modules' => ($append_modules)
        ];
    }

    public static function compileSencha($client = 'default')
    {


        if (App::configuration('ext-compiler', 'sencha_compiler_command', '') == '') throw new \Exception("sencha_compiler_command not defined");
        if (App::configuration('ext-compiler', 'sencha_compiler_sdk', '') == '') throw new \Exception("sencha_compiler_sdk not defined");

        $sencha_compiler_source = App::configuration('ext-compiler', 'sencha_compiler_source', false);
        if (!$sencha_compiler_source) {
            $sencha_compiler_source = dirname(__DIR__, 1) . '/compiler_source/Tualo';
        }

        list($copiedfiles, $append_modules) = self::copy($client);


        //        ini_set('memory_limit', '2024M');

        chdir(self::getBuildPath($client));

        $params = [];
        if ($java_options = App::configuration('ext-compiler', 'java_options', false)) {
            $params[] = '_JAVA_OPTIONS="' . $java_options . '"';
        }
        if ($openssl_conf = App::configuration('ext-compiler', 'openssl_conf', false)) {
            $params[] = 'OPENSSL_CONF="' . $openssl_conf . '"';
        }
        if ($java_home = App::configuration('ext-compiler', 'install4j_java_home', false)) {
            $params[] = 'INSTALL4J_JAVA_HOME="' . $java_home . '"';
        }

        $params[] = App::configuration('ext-compiler', 'sencha_compiler_command', '');

        $params[] = 'build';
        if (App::configuration('ext-compiler', 'sencha_compiler_toolkit', '') != '') $params[] = App::configuration('ext-compiler', 'sencha_compiler_toolkit', '');


        $result = [];
        $return_code = 0;
        $data = [];
        $index = 0;

        if (App::configuration('ext-compiler', 'use_tualo_compiler', '') != '') {
            /*
extjsc build [-app <directory>] [-out <directory>] [-toolkit classic|modern] [-platform desktop|phone|tablet] [-mode development|production] [-normalize-let-const] [-minify] [-source-map]
            */
            $params = [
                App::configuration('ext-compiler', 'use_tualo_compiler', 'ls'),
                'build',
                '-app',
                escapeshellarg(self::getBuildPath($client)),
                '-out',
                escapeshellarg(App::get('tempPath') . '/ext-build')
            ];
            echo implode(' ', $params);

            exec(implode(' ', $params), $result, $return_code);
            $data = $result;
            $index = 0;
        } else {

            // if (isset($config['sencha_pass_path'])) $params[] = $config['sencha_pass_path'];

            exec(implode(' ', $params), $result, $return_code);
            $data = [];
            $index = 0;
            foreach ($result as $row) {
                $index++;
                preg_match('/(?P<level>\[(\w+)\])\s(?P<note>.+)/', $row, $matches, PREG_OFFSET_CAPTURE);
                if (!isset($matches['level'][0])) {
                    continue;
                }
                if (!isset($matches['note'][0])) {
                    continue;
                }
                $data[] = [
                    'index' => $index,
                    'note' => str_replace(self::getBuildPath($client), '.', $matches['note'][0]),
                    'level' => $matches['level'][0]
                ];
            }

            if ($return_code == 0) {
                $res = Helper::copySource(Helper::getBuildPath($client) . '/build/production/Tualo', Helper::getCachePath($client));

                self::extract($client);

                SystemFile::removeSystemFileByPackage('extjscmplr');
            }
        }
        return [
            'return_code' => $return_code,
            // 'cmd' => implode(' ', $params),
            // 'pwd' => self::getBuildPath($client),
            'result' => ($result),
            'data' => ($data)
        ];
    }
}
