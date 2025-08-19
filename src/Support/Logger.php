<?php
namespace WCSAA\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Logger {
    public static function log( $message, $context = array(), $level = 'info' ) {
        if ( get_option( 'wcsaia_enable_logging', 'yes' ) !== 'yes' ) {
            return;
        }
        if ( function_exists( 'wc_get_logger' ) ) {
            $logger  = wc_get_logger();
            $source  = 'wc-smart-ai-agent';
            $context = is_array( $context ) ? $context : array( 'data' => $context );
            switch ( $level ) {
                case 'error':
                    $logger->error( self::format_message( $message ), array( 'source' => $source ) + $context );
                    break;
                case 'warning':
                    $logger->warning( self::format_message( $message ), array( 'source' => $source ) + $context );
                    break;
                case 'debug':
                    $logger->debug( self::format_message( $message ), array( 'source' => $source ) + $context );
                    break;
                default:
                    $logger->info( self::format_message( $message ), array( 'source' => $source ) + $context );
                    break;
            }
        }
    }

    private static function format_message( $message ) {
        if ( is_array( $message ) || is_object( $message ) ) {
            return wp_json_encode( $message );
        }
        return (string) $message;
    }
}
