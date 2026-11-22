<?php

namespace Tualo\Office\ExtJSCompiler\Routes;

use DOMDocument;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\Basic\Route as BasicRoute;
use Tualo\Office\Basic\IRoute;
use Tualo\Office\PUG\CIDR;
use Tualo\Office\ExtJSCompiler\Helper;

class Read extends \Tualo\Office\Basic\RouteWrapper
{

    public static function scope(): string
    {
        $scope = 'basic';


        $baseDir = Helper::getCachePath(Helper::getCurrentClient());



        if (App::configuration('ext-compiler', 'tualojs', 0) == 1) {
            if (!file_exists($baseDir . '/app.js')) {
                App::logger('Compiler')->warning('Bitte default compilieren', [Helper::getCachePath(Helper::getCurrentClient())]);
                App::set('message', $baseDir . '/app.js' . ' Bootstrap file not found, please compile the ExtJS application first <a href="./compiler" target="_blank">here</a>');
                App::set('maintanceMode', 'on');
            }
        } else {
            $requestedFile = 'bootstrap.js';
            if (!file_exists($baseDir . '/' . $requestedFile)) {
                App::logger('Compiler')->warning('Bitte default compilieren', [Helper::getCachePath(Helper::getCurrentClient())]);
                App::set('message', 'Bootstrap file not found, please compile the ExtJS application first <a href="./compiler" target="_blank">here</a>');
                App::set('maintanceMode', 'on');
            }
        }


        if ((App::get('maintanceMode') == 'on'))
            $scope = 'basic';


        /*
        if (is_null(App::get('session')) || !App::get('session')->isLoggedIn()) {
            // wenn aufruf von localhost, dann basic
            if (!isset($_SERVER['REMOTE_ADDR']) || ($_SERVER['REMOTE_ADDR'] == '127.0.0.1')) {
                $scope = 'basic';
            }
        }
        */

        if (!App::needsActiveLogin('compiler'))
            $scope = 'basic';

        return $scope;
    }
    public static function register()
    {

        BasicRoute::add('/phpinfo', function ($matches) {
            if (App::configuration('compiler', 'phpinfo', false) !== true) {
                phpinfo();
                exit();
            }
            // 
            exit();
        }, ['get', 'post'], true, [], self::scope());

        BasicRoute::add('/compiler_extract', function ($matches) {

            Helper::extract(Helper::getCurrentClient());
            App::contenttype('application/json');
            App::result('success', true);
        }, ['get', 'post'], true, [], self::scope());


        BasicRoute::add('/compiler_files', function ($matches) {
            App::result('files', Helper::getFiles());
            App::result('success', true);
            App::contenttype('application/json');
        }, ['get', 'post'], true, [], self::scope());


        BasicRoute::add('/compiler_copy', function ($matches) {

            App::result('compile', Helper::copySource(Helper::getCurrentClient(), Helper::getCachePath(Helper::getCurrentClient())));
            App::result('success', true);
            App::contenttype('application/json');
        }, ['get', 'post'], true, [], self::scope());



        // check needsActiveLogin
        // filter ip addess by CIDR in the configuration
        BasicRoute::add('/compiler', function ($matches) {
            App::contenttype('application/json');


            try {

                // $res = Helper::compile('default');

                $client = Helper::getCurrentClient();

                $res = Helper::compile($client);
                App::result('compile', $res);

                if ($res['return_code'] != 0) {
                    foreach ($res['data'] as $row) {
                        if ($row['level'] == '[ERR]') {
                            App::result('msg', $row['note']);
                            break;
                        }
                    }
                    if ($res['return_code'] == 127) {
                        App::result('msg', 'compiler not found');
                    }
                    App::result('success', false);
                } else {

                    App::result('success', true);
                }
            } catch (\Exception $e) {
                App::result('msg', $e->getMessage());
                BasicRoute::$finished = true;
            }
        }, ['get', 'post'], !(App::get('maintanceMode') == 'on')  || App::needsActiveLogin('compiler'), [], self::scope());
    }
}
