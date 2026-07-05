# ZKTeco Attendance Agent

Small PHP agent for pulling attendance logs from a ZKTeco biometric device and pushing them to a Laravel API.

## Requirements

- PHP with the `curl` extension enabled
- Composer
- A reachable ZKTeco device on the same network
- A Laravel project with an API endpoint that accepts biometric logs
- A Laravel API token, such as a Sanctum personal access token

## Installation

Install PHP dependencies:

```bash
composer require rats/zkteco
```

Create your local environment file:

```bash
cp .env.example .env
```

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

## Configure the ZKTeco Device

Update `.env` with your device details:

```env
ZKTECO_DEVICE_IP=192.168.1.50
ZKTECO_DEVICE_PORT=4370
```

Common ZKTeco devices use port `4370`, but use the port configured on your actual device.

Make sure:

- The computer running this agent can ping the device IP.
- The device and computer are on the same network or reachable through routing/VPN.
- The device is not blocked by a firewall.
- The ZKTeco device SDK connection is enabled on the device.

## Configure Laravel Push Settings

Update `.env` with your Laravel API settings:

```env
BRANCH_ID=1
API_URL=http://127.0.0.1:8000/api/biometric-logs
API_TOKEN=YOUR_SANCTUM_TOKEN
API_VERIFY_SSL=false
MAX_RETRIES=3
BATCH_SIZE=500
```

Use `API_VERIFY_SSL=true` in production when your Laravel project has a valid HTTPS certificate.

## Laravel API Setup

In your Laravel project, create a protected route that receives the logs.

Example route in `routes/api.php`:

```php
use App\Http\Controllers\BiometricLogController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->post('/biometric-logs', [BiometricLogController::class, 'store']);
```

Example payload sent by this agent:

```json
{
  "branch_id": 1,
  "source": "zkteco-agent",
  "logs": []
}
```

Your Laravel controller should:

- Validate `branch_id`, `source`, and `logs`.
- Store each attendance record in your database.
- Ignore or handle duplicate attendance entries.
- Return a JSON response with optional `inserted`, `duplicates`, and `failed` counts.

Example successful response:

```json
{
  "data": {
    "inserted": 10,
    "duplicates": 2,
    "failed": 0
  }
}
```

## Create a Laravel Sanctum Token

If your Laravel app uses Sanctum, create a token for the user or service account that may push biometric logs.

Example in Laravel Tinker:

```bash
php artisan tinker
```

```php
$user = App\Models\User::first();
$token = $user->createToken('zkteco-agent')->plainTextToken;
echo $token;
```

Copy the token into this agent's `.env`:

```env
API_TOKEN=paste-token-here
```

## Run a Sync

Run the sync script:

```bash
php sync.php
```

The agent will:

1. Connect to the ZKTeco device.
2. Fetch attendance logs.
3. Skip logs older than the last successful sync.
4. Push new logs to the Laravel API in batches.
5. Retry only the batch that fails.
6. Save the latest sync timestamp after every batch succeeds.

Logs are written to:

```text
storage/logs/sync.log
```

The last successful sync timestamp is stored in:

```text
storage/queue/last_sync.txt
```

## Schedule Automatic Sync

### Windows Task Scheduler

Create a scheduled task that runs:

```powershell
php "C:\path\to\zkteco-agent\sync.php"
```

Set the working directory to the project folder:

```text
C:\path\to\zkteco-agent
```

### Linux Cron

Run every minute:

```cron
* * * * * cd /path/to/zkteco-agent && php sync.php >> storage/logs/cron.log 2>&1
```

## Environment Variables

| Variable | Description |
| --- | --- |
| `ZKTECO_DEVICE_IP` | IP address of the ZKTeco device |
| `ZKTECO_DEVICE_PORT` | ZKTeco SDK/device port |
| `BRANCH_ID` | Branch/location ID sent to Laravel |
| `API_URL` | Laravel API endpoint that receives logs |
| `API_TOKEN` | Bearer token used for API authentication |
| `API_VERIFY_SSL` | Whether cURL should verify HTTPS certificates |
| `MAX_RETRIES` | Number of retry attempts for failed API pushes |
| `BATCH_SIZE` | Logs per API request, constrained to 250–500 |
| `LOG_FILE` | Local path for sync logs |
| `LAST_SYNC_FILE` | Local path for last successful sync state |

## Troubleshooting

- `Failed to connect to ZKTeco device`: check device IP, port, network reachability, and firewall rules.
- `HTTP 401`: check the Laravel Sanctum token and `auth:sanctum` setup.
- `HTTP 404`: check that `API_URL` matches your Laravel route.
- `HTTP 422`: check Laravel validation errors and the payload shape.
- SSL errors: use a valid HTTPS certificate or set `API_VERIFY_SSL=false` for local development only.
- Duplicate logs: handle uniqueness in Laravel using employee/user ID plus timestamp.

## Project Files

- `sync.php` runs the full sync process.
- `device.php` connects to ZKTeco and fetches attendance logs.
- `push.php` pushes logs to Laravel with retry handling.
- `config.php` loads `.env` and returns app configuration.
- `.env.example` documents all configurable values.
