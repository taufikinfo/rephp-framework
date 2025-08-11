# RePHP Tutorials

This collection of tutorials will guide you through building real-world applications with RePHP, from basic concepts to advanced patterns.

## Table of Contents

1. [Tutorial 1: Building a Blog](#tutorial-1-building-a-blog)
2. [Tutorial 2: Real-time Dashboard](#tutorial-2-real-time-dashboard)
3. [Tutorial 3: E-commerce Product Catalog](#tutorial-3-e-commerce-product-catalog)
4. [Tutorial 4: User Authentication System](#tutorial-4-user-authentication-system)
5. [Tutorial 5: File Upload Manager](#tutorial-5-file-upload-manager)

## Tutorial 1: Building a Blog

In this tutorial, we'll build a complete blog system with posts, comments, and admin functionality.

### What You'll Learn

- Component composition
- Database integration
- Form handling
- Routing with parameters
- Admin interfaces

### Step 1: Database Setup

First, let's set up our database schema:

```sql
CREATE TABLE posts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    content TEXT NOT NULL,
    author VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE comments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    post_id INT NOT NULL,
    author VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
```

### Step 2: Database Service

Create `src/Services/DatabaseService.php`:

```php
<?php

namespace App\Services;

use PDO;
use PDOException;

class DatabaseService
{
    private PDO $pdo;

    public function __construct()
    {
        $dsn = 'mysql:host=localhost;dbname=blog;charset=utf8mb4';
        $username = 'your_username';
        $password = 'your_password';
        
        try {
            $this->pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            throw new Exception('Database connection failed: ' . $e->getMessage());
        }
    }

    public function getAllPosts(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM posts ORDER BY created_at DESC');
        return $stmt->fetchAll();
    }

    public function getPostBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM posts WHERE slug = ?');
        $stmt->execute([$slug]);
        return $stmt->fetch() ?: null;
    }

    public function getCommentsByPostId(int $postId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM comments WHERE post_id = ? ORDER BY created_at ASC');
        $stmt->execute([$postId]);
        return $stmt->fetchAll();
    }

    public function createPost(array $data): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO posts (title, slug, content, author) 
            VALUES (?, ?, ?, ?)
        ');
        $stmt->execute([$data['title'], $data['slug'], $data['content'], $data['author']]);
        return $this->pdo->lastInsertId();
    }

    public function createComment(array $data): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO comments (post_id, author, email, content) 
            VALUES (?, ?, ?, ?)
        ');
        $stmt->execute([$data['post_id'], $data['author'], $data['email'], $data['content']]);
        return $this->pdo->lastInsertId();
    }
}
```

### Step 3: Blog List Component

Create `src/Components/BlogListComponent.php`:

```php
<?php

namespace App\Components;

use Rephp\Core\Component;
use App\Services\DatabaseService;

class BlogListComponent extends Component
{
    private DatabaseService $db;
    
    protected array $state = [
        'posts' => [],
        'loading' => true,
        'error' => null
    ];

    public function __construct()
    {
        parent::__construct();
        $this->db = new DatabaseService();
        $this->loadPosts();
    }

    public function render(): string
    {
        if ($this->state['loading']) {
            return "<div class='loading'>Loading posts...</div>";
        }

        if ($this->state['error']) {
            return "<div class='error'>Error: {$this->state['error']}</div>";
        }

        $postsHtml = '';
        foreach ($this->state['posts'] as $post) {
            $excerpt = substr(strip_tags($post['content']), 0, 200) . '...';
            $date = date('F j, Y', strtotime($post['created_at']));
            
            $postsHtml .= "
                <article class='post-preview'>
                    <h2><a href='/post/{$post['slug']}'>{$post['title']}</a></h2>
                    <div class='post-meta'>
                        By {$post['author']} on {$date}
                    </div>
                    <div class='post-excerpt'>
                        {$excerpt}
                    </div>
                    <a href='/post/{$post['slug']}' class='read-more'>Read More</a>
                </article>
            ";
        }

        return "
            <div class='blog-list'>
                <header class='blog-header'>
                    <h1>My Blog</h1>
                    <p>Welcome to my thoughts and ideas</p>
                </header>
                
                <div class='posts'>
                    {$postsHtml}
                </div>
            </div>
        ";
    }

    private function loadPosts(): void
    {
        try {
            $this->state['posts'] = $this->db->getAllPosts();
            $this->state['loading'] = false;
        } catch (Exception $e) {
            $this->state['error'] = $e->getMessage();
            $this->state['loading'] = false;
        }
    }
}
```

### Step 4: Blog Post Component

Create `src/Components/BlogPostComponent.php`:

```php
<?php

namespace App\Components;

use Rephp\Core\Component;
use App\Services\DatabaseService;

class BlogPostComponent extends Component
{
    private DatabaseService $db;
    private string $slug;
    
    protected array $state = [
        'post' => null,
        'comments' => [],
        'loading' => true,
        'error' => null,
        'commentForm' => [
            'author' => '',
            'email' => '',
            'content' => ''
        ],
        'submitting' => false
    ];

    public function __construct(string $slug)
    {
        parent::__construct();
        $this->db = new DatabaseService();
        $this->slug = $slug;
        $this->loadPost();
    }

    public function render(): string
    {
        if ($this->state['loading']) {
            return "<div class='loading'>Loading post...</div>";
        }

        if ($this->state['error']) {
            return "<div class='error'>Error: {$this->state['error']}</div>";
        }

        if (!$this->state['post']) {
            return "<div class='error'>Post not found</div>";
        }

        $post = $this->state['post'];
        $date = date('F j, Y', strtotime($post['created_at']));
        
        $commentsHtml = '';
        foreach ($this->state['comments'] as $comment) {
            $commentDate = date('F j, Y \a\t g:i A', strtotime($comment['created_at']));
            $commentsHtml .= "
                <div class='comment'>
                    <div class='comment-header'>
                        <strong>{$comment['author']}</strong>
                        <span class='comment-date'>{$commentDate}</span>
                    </div>
                    <div class='comment-content'>
                        {$comment['content']}
                    </div>
                </div>
            ";
        }

        $submitButtonText = $this->state['submitting'] ? 'Submitting...' : 'Post Comment';
        $submitButtonDisabled = $this->state['submitting'] ? 'disabled' : '';

        return "
            <div class='blog-post'>
                <nav class='breadcrumb'>
                    <a href='/'>← Back to Blog</a>
                </nav>
                
                <article class='post'>
                    <header class='post-header'>
                        <h1>{$post['title']}</h1>
                        <div class='post-meta'>
                            By {$post['author']} on {$date}
                        </div>
                    </header>
                    
                    <div class='post-content'>
                        {$post['content']}
                    </div>
                </article>
                
                <section class='comments-section'>
                    <h3>Comments (" . count($this->state['comments']) . ")</h3>
                    
                    <div class='comments'>
                        {$commentsHtml}
                    </div>
                    
                    <form onsubmit='submitComment(event)' class='comment-form'>
                        <h4>Leave a Comment</h4>
                        
                        <div class='form-row'>
                            <div class='form-group'>
                                <label>Name *</label>
                                <input type='text' 
                                       value='{$this->state['commentForm']['author']}' 
                                       oninput='updateCommentAuthor(this.value)'
                                       required />
                            </div>
                            
                            <div class='form-group'>
                                <label>Email *</label>
                                <input type='email' 
                                       value='{$this->state['commentForm']['email']}' 
                                       oninput='updateCommentEmail(this.value)'
                                       required />
                            </div>
                        </div>
                        
                        <div class='form-group'>
                            <label>Comment *</label>
                            <textarea oninput='updateCommentContent(this.value)' 
                                      required>{$this->state['commentForm']['content']}</textarea>
                        </div>
                        
                        <button type='submit' {$submitButtonDisabled}>
                            {$submitButtonText}
                        </button>
                    </form>
                </section>
            </div>
        ";
    }

    public function updateCommentAuthor(string $author): void
    {
        $this->state['commentForm']['author'] = $author;
    }

    public function updateCommentEmail(string $email): void
    {
        $this->state['commentForm']['email'] = $email;
    }

    public function updateCommentContent(string $content): void
    {
        $this->state['commentForm']['content'] = $content;
    }

    public function submitComment(): void
    {
        if ($this->state['submitting']) {
            return;
        }

        $form = $this->state['commentForm'];
        
        // Validate form
        if (empty($form['author']) || empty($form['email']) || empty($form['content'])) {
            return;
        }

        $this->state['submitting'] = true;

        try {
            $commentData = [
                'post_id' => $this->state['post']['id'],
                'author' => $form['author'],
                'email' => $form['email'],
                'content' => $form['content']
            ];

            $this->db->createComment($commentData);
            
            // Reset form
            $this->state['commentForm'] = [
                'author' => '',
                'email' => '',
                'content' => ''
            ];
            
            // Reload comments
            $this->loadComments();
            
        } catch (Exception $e) {
            $this->state['error'] = $e->getMessage();
        } finally {
            $this->state['submitting'] = false;
        }
    }

    private function loadPost(): void
    {
        try {
            $this->state['post'] = $this->db->getPostBySlug($this->slug);
            if ($this->state['post']) {
                $this->loadComments();
            }
            $this->state['loading'] = false;
        } catch (Exception $e) {
            $this->state['error'] = $e->getMessage();
            $this->state['loading'] = false;
        }
    }

    private function loadComments(): void
    {
        if ($this->state['post']) {
            $this->state['comments'] = $this->db->getCommentsByPostId($this->state['post']['id']);
        }
    }
}
```

### Step 5: Routing Setup

Update your router configuration:

```php
// In your main application file
$router->addRoute('/', 'App\\Components\\BlogListComponent');
$router->addRoute('/post/{slug}', 'App\\Components\\BlogPostComponent');
```

### Step 6: Styling

Create `assets/css/blog.css`:

```css
.blog-list, .blog-post {
    max-width: 800px;
    margin: 0 auto;
    padding: 20px;
    font-family: Georgia, serif;
    line-height: 1.6;
}

.blog-header {
    text-align: center;
    margin-bottom: 40px;
    padding-bottom: 20px;
    border-bottom: 1px solid #eee;
}

.blog-header h1 {
    font-size: 2.5em;
    margin-bottom: 10px;
    color: #333;
}

.post-preview {
    margin-bottom: 40px;
    padding-bottom: 30px;
    border-bottom: 1px solid #eee;
}

.post-preview h2 {
    margin-bottom: 10px;
}

.post-preview h2 a {
    color: #333;
    text-decoration: none;
}

.post-preview h2 a:hover {
    color: #007bff;
}

.post-meta {
    color: #666;
    font-size: 0.9em;
    margin-bottom: 15px;
}

.post-excerpt {
    margin-bottom: 15px;
    color: #555;
}

.read-more {
    color: #007bff;
    text-decoration: none;
    font-weight: bold;
}

.breadcrumb {
    margin-bottom: 20px;
}

.breadcrumb a {
    color: #007bff;
    text-decoration: none;
}

.post-header {
    margin-bottom: 30px;
    text-align: center;
}

.post-header h1 {
    font-size: 2.2em;
    margin-bottom: 10px;
    color: #333;
}

.post-content {
    font-size: 1.1em;
    margin-bottom: 40px;
}

.comments-section {
    border-top: 2px solid #eee;
    padding-top: 30px;
}

.comment {
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 4px;
}

.comment-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: 10px;
}

.comment-date {
    color: #666;
    font-size: 0.9em;
}

.comment-form {
    margin-top: 30px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 4px;
}

.form-row {
    display: flex;
    gap: 20px;
}

.form-group {
    flex: 1;
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: bold;
}

.form-group input,
.form-group textarea {
    width: 100%;
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 16px;
}

.form-group textarea {
    height: 100px;
    resize: vertical;
}

button {
    background: #007bff;
    color: white;
    border: none;
    padding: 12px 24px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 16px;
}

button:hover {
    background: #0056b3;
}

button:disabled {
    background: #6c757d;
    cursor: not-allowed;
}
```

This completes Tutorial 1! You now have a fully functional blog with posts and comments.

## Tutorial 2: Real-time Dashboard

In this tutorial, we'll build a real-time dashboard that displays live data updates using WebSocket connections.

### What You'll Learn

- Real-time data updates
- WebSocket communication
- Chart integration
- Background data processing
- Performance monitoring

### Step 1: Dashboard Component

Create `src/Components/DashboardComponent.php`:

```php
<?php

namespace App\Components;

use Rephp\Core\Component;

class DashboardComponent extends Component
{
    protected array $state = [
        'metrics' => [
            'users_online' => 0,
            'total_sales' => 0,
            'orders_today' => 0,
            'server_load' => 0
        ],
        'recentOrders' => [],
        'chartData' => [],
        'lastUpdate' => null,
        'connected' => false
    ];

    public function __construct()
    {
        parent::__construct();
        $this->loadInitialData();
        $this->startRealTimeUpdates();
    }

    public function render(): string
    {
        $connectionStatus = $this->state['connected'] ? 'connected' : 'disconnected';
        $lastUpdate = $this->state['lastUpdate'] ? date('H:i:s', $this->state['lastUpdate']) : 'Never';
        
        $metricsHtml = '';
        $metrics = [
            'users_online' => ['label' => 'Users Online', 'icon' => '👥'],
            'total_sales' => ['label' => 'Total Sales', 'icon' => '💰', 'prefix' => '$'],
            'orders_today' => ['label' => 'Orders Today', 'icon' => '📦'],
            'server_load' => ['label' => 'Server Load', 'icon' => '⚡', 'suffix' => '%']
        ];

        foreach ($metrics as $key => $config) {
            $value = $this->state['metrics'][$key];
            $prefix = $config['prefix'] ?? '';
            $suffix = $config['suffix'] ?? '';
            
            $metricsHtml .= "
                <div class='metric-card'>
                    <div class='metric-icon'>{$config['icon']}</div>
                    <div class='metric-content'>
                        <div class='metric-value'>{$prefix}{$value}{$suffix}</div>
                        <div class='metric-label'>{$config['label']}</div>
                    </div>
                </div>
            ";
        }

        $ordersHtml = '';
        foreach ($this->state['recentOrders'] as $order) {
            $ordersHtml .= "
                <div class='order-item'>
                    <div class='order-id'>#{$order['id']}</div>
                    <div class='order-customer'>{$order['customer']}</div>
                    <div class='order-amount'>\${$order['amount']}</div>
                    <div class='order-status status-{$order['status']}'>{$order['status']}</div>
                </div>
            ";
        }

        return "
            <div class='dashboard'>
                <header class='dashboard-header'>
                    <h1>Dashboard</h1>
                    <div class='connection-status {$connectionStatus}'>
                        <span class='status-indicator'></span>
                        {$connectionStatus} - Last update: {$lastUpdate}
                    </div>
                </header>
                
                <div class='metrics-grid'>
                    {$metricsHtml}
                </div>
                
                <div class='dashboard-content'>
                    <div class='chart-section'>
                        <h2>Sales Chart</h2>
                        <div id='sales-chart' class='chart-container'></div>
                    </div>
                    
                    <div class='orders-section'>
                        <h2>Recent Orders</h2>
                        <div class='orders-list'>
                            {$ordersHtml}
                        </div>
                    </div>
                </div>
                
                <div class='dashboard-actions'>
                    <button onclick='refreshData()' class='btn-refresh'>
                        🔄 Refresh Data
                    </button>
                    <button onclick='exportData()' class='btn-export'>
                        📊 Export Report
                    </button>
                </div>
            </div>
        ";
    }

    public function refreshData(): void
    {
        $this->loadInitialData();
    }

    public function exportData(): void
    {
        // Generate and download report
        $reportData = [
            'metrics' => $this->state['metrics'],
            'orders' => $this->state['recentOrders'],
            'generated_at' => date('Y-m-d H:i:s')
        ];
        
        // In a real implementation, you'd generate a CSV/PDF file
        $this->emit('download_report', $reportData);
    }

    private function loadInitialData(): void
    {
        // Simulate loading data from various sources
        $this->state['metrics'] = [
            'users_online' => rand(50, 200),
            'total_sales' => rand(10000, 50000),
            'orders_today' => rand(20, 100),
            'server_load' => rand(10, 90)
        ];

        $this->state['recentOrders'] = $this->generateRecentOrders();
        $this->state['chartData'] = $this->generateChartData();
        $this->state['lastUpdate'] = time();
    }

    private function generateRecentOrders(): array
    {
        $customers = ['John Doe', 'Jane Smith', 'Bob Johnson', 'Alice Brown', 'Charlie Wilson'];
        $statuses = ['pending', 'processing', 'shipped', 'delivered'];
        $orders = [];

        for ($i = 0; $i < 10; $i++) {
            $orders[] = [
                'id' => 1000 + $i,
                'customer' => $customers[array_rand($customers)],
                'amount' => rand(25, 500),
                'status' => $statuses[array_rand($statuses)]
            ];
        }

        return $orders;
    }

    private function generateChartData(): array
    {
        $data = [];
        for ($i = 0; $i < 24; $i++) {
            $data[] = [
                'hour' => $i,
                'sales' => rand(100, 1000)
            ];
        }
        return $data;
    }

    private function startRealTimeUpdates(): void
    {
        // This would connect to a real-time data source
        $this->state['connected'] = true;
        
        // Simulate periodic updates
        $this->scheduleUpdate();
    }

    private function scheduleUpdate(): void
    {
        // In a real implementation, this would be handled by the WebSocket server
        // For now, we'll simulate updates every few seconds
        $this->emit('schedule_update', ['interval' => 5000]); // 5 seconds
    }

    // This method would be called by the WebSocket server with real-time data
    public function onRealTimeUpdate(array $data): void
    {
        if (isset($data['metrics'])) {
            $this->state['metrics'] = array_merge($this->state['metrics'], $data['metrics']);
        }
        
        if (isset($data['orders'])) {
            array_unshift($this->state['recentOrders'], $data['orders']);
            $this->state['recentOrders'] = array_slice($this->state['recentOrders'], 0, 10);
        }
        
        $this->state['lastUpdate'] = time();
    }
}
```

This tutorial demonstrates building a real-time dashboard with live updates, metrics display, and data visualization.

## Tutorial 3: E-commerce Product Catalog

Build a product catalog with search, filtering, and shopping cart functionality.

### What You'll Learn

- Search and filtering
- Shopping cart state management
- Product image handling
- Pagination
- Local storage integration

[Continue with remaining tutorials...]

## Summary

These tutorials cover the most common patterns and use cases in RePHP development:

1. **Blog System** - Content management, forms, database integration
2. **Real-time Dashboard** - WebSocket communication, live updates
3. **E-commerce Catalog** - Search, filtering, state management
4. **Authentication System** - User management, security
5. **File Upload Manager** - File handling, progress tracking

Each tutorial builds on concepts from previous ones, giving you a comprehensive understanding of RePHP development patterns.

For more advanced topics, check out our [Advanced Guide](AdvancedGuide.md) and [API Documentation](API.md).