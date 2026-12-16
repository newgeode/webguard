<?php

namespace NewGeode\WebGuard\Models;


use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

use Illuminate\Http\Request;

use Throwable;

class WebGuardLogs extends Model {

    const UPDATED_AT = null;

    protected $fillable = [
        'reason',
        'message',
        'ip',
        'method',
        'path',
        'useragent',
        'status',
    ];

    public function __construct(array $attributes = []){
        parent::__construct($attributes);
        $this->table = config('webguard.package.log.database.table_name', 'ng_webguard_logs');
    }

    /**
     * Log an event to the WebGuard logs.
     *
     * @param Request $request The HTTP request instance.
     * @param string $reason A short reason for the log entry.
     * @param string $message A detailed message for the log entry.
     * @param int $status The HTTP status code associated with the event.
     */
    public static function logEvent(Request $request, string $reason, string $message, int $status): void {

        $data = [
            'reason' => $reason,
            'message' => $message,
            'ip' => $request->ip(),
            'method' => $request->method(),
            'path' => $request->path(),
            'useragent' => $request->userAgent(),
            'status' => $status,
        ];
        
        try{

            switch(config('webguard.package.log.default')){
                case 'database': self::create($data); break;
                default: Log::channel(config('webguard.package.log.file.channel', 'webguard'))->info($message, $data);
            }

        }catch(Throwable $exception){

            Log::error('Unable to create WebGuard log entry', [
                'ip' => request()->ip(),
                'exception' => $exception,
            ]);
            
            Log::info($message, $data);
        }
    }
    
}