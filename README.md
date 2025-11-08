# Test Yo Print

Laravel application for uploading and processing CSV files with queue system.

## Requirements

- PHP >= 8.3
- Composer
- Node.js & NPM
- Redis
- SQLite

## Installation

### 1. Clone Repository

```bash
git clone <repository-url>
cd test-yo-print
```

### 2. Install Dependencies

```bash
composer install
npm install
```

### 3. Setup Environment

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Install Redis

#### macOS (using Homebrew)
```bash
brew install redis
brew services start redis
```

#### Ubuntu/Debian
```bash
sudo apt update
sudo apt install redis-server
sudo systemctl start redis
sudo systemctl enable redis
```

#### Windows
Download and install from: https://github.com/microsoftarchive/redis/releases

Or using WSL:
```bash
sudo apt update
sudo apt install redis-server
sudo service redis-server start
```

### 5. Configure Redis in Laravel

Make sure the `.env` file has Redis configuration:

```env
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### 6. Run Database Migration

```bash
php artisan migrate
```

### 7. Build Assets (Optional for development)

```bash
npm run build
```

## Running the Application

### 1. Start Development Server

```bash
php artisan serve
```

The application will run at `http://localhost:8000`

### 2. Start Queue Worker

Open a new terminal and run:

```bash
php artisan queue:work
```

**Important:** The queue worker must be running to process jobs dispatched to the queue.

### 3. Start Development with Hot Reload (Optional)

For development with hot reload on the frontend:

```bash
npm run dev
```

Run this in a separate terminal from `php artisan serve`.

## How It Works

1. User uploads a CSV file through the upload form
2. File is saved and a job is dispatched to the queue
3. Queue worker (`php artisan queue:work`) processes the CSV file
4. Data from CSV is imported to the database

## Notes

- Make sure Redis is running before starting the queue worker
- The queue worker must run continuously to process jobs
- For production, use a process manager like Supervisor to keep the queue worker running

## Troubleshooting

### Queue Worker Not Running
- Make sure Redis is installed and running
- Check Redis configuration in the `.env` file
- Make sure `QUEUE_CONNECTION=redis` is set in the `.env` file

### Migration Error
- Make sure the database is created (for SQLite, the `database/database.sqlite` file must exist)
- Make sure database file/directory permissions are correct

### Redis Connection Error
- Make sure Redis service is running: `redis-cli ping` (should return `PONG`)
- Check Redis host and port in the `.env` file
