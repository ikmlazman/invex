<?php
session_start();
require_once 'connect.php';

$currentRole = $_SESSION['role'] ?? 'guest';
$currentUsername = $_SESSION['username'] ?? 'Guest User';

$successMsg = '';
$errorMsg = '';

if (isset($_SESSION['flash_success'])) {
    $successMsg = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (isset($_SESSION['flash_error'])) {
    $errorMsg = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// 1. Handle Creating a New Post (authenticated users only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_post'])) {
    if (empty($_SESSION['logged_in']) || $currentRole === 'guest') {
        $_SESSION['flash_error'] = "Please sign in to publish a post.";
        header("Location: login1.php");
        exit();
    }
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? 'Announcement');
    $content = trim($_POST['content'] ?? '');
    $author = !empty($_SESSION['username']) ? $_SESSION['username'] : 'Staff';
    $roleToSave = $currentRole;
    $notifyTelegram = isset($_POST['notify_telegram']);

    if ($title === '' || $content === '') {
        $errorMsg = "Validation Error: Please enter both a post title and message content.";
    } else {
        $safeTitle = invex_escape($con, $title);
        $safeCategory = invex_escape($con, $category);
        $safeContent = invex_escape($con, $content);
        $safeAuthor = invex_escape($con, $author);
        $safeRole = invex_escape($con, $roleToSave);

        $insertSql = "INSERT INTO `posts` (`title`, `category`, `content`, `author_name`, `author_role`, `created_at`)
                      VALUES ('$safeTitle', '$safeCategory', '$safeContent', '$safeAuthor', '$safeRole', NOW())";
        if (invex_query($con, $insertSql)) {
            if ($notifyTelegram) {
                $message = "[Invex Post - $category]\nTitle: $title\nBy: $author (" . ucfirst($roleToSave) . ")\n\n$content";
                invex_send_telegram_channel('admin', $message);
            }
            $_SESSION['flash_success'] = "Post published successfully.";
            header("Location: posts.php");
            exit();
        } else {
            $errorMsg = "Failed to publish post: " . invex_error($con);
        }
    }
}

// 2. Handle Adding a Comment to a Post (authenticated users only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_post_comment'])) {
    if (empty($_SESSION['logged_in']) || $currentRole === 'guest') {
        $_SESSION['flash_error'] = "Please sign in to add a comment.";
        header("Location: login1.php");
        exit();
    }
    $postId = (int)($_POST['post_id'] ?? 0);
    $commentText = trim($_POST['comment_text'] ?? '');
    $author = !empty($_SESSION['username']) ? $_SESSION['username'] : 'User';
    $roleToSave = $currentRole;

    if ($postId <= 0 || $commentText === '') {
        $errorMsg = "Comment Error: Please enter a comment message before submitting.";
    } else {
        $safeComment = invex_escape($con, $commentText);
        $safeAuthor = invex_escape($con, $author);
        $safeRole = invex_escape($con, $roleToSave);

        $insComment = "INSERT INTO `post_comments` (`post_id`, `author_name`, `author_role`, `comment_text`, `created_at`)
                       VALUES ($postId, '$safeAuthor', '$safeRole', '$safeComment', NOW())";
        if (invex_query($con, $insComment)) {
            $_SESSION['flash_success'] = "Comment added to post.";
            header("Location: posts.php");
            exit();
        } else {
            $errorMsg = "Database Error saving comment: " . invex_error($con);
        }
    }
}

// 3. Handle Deleting a Post (admin or post author only)
if (isset($_GET['delete_post'])) {
    if (empty($_SESSION['logged_in']) || $currentRole === 'guest') {
        header("Location: login1.php");
        exit();
    }
    $deleteId = (int)$_GET['delete_post'];
    if ($deleteId > 0) {
        $checkRes = invex_query($con, "SELECT author_name FROM `posts` WHERE `post_id` = $deleteId");
        $postRow = $checkRes ? invex_fetch_assoc($checkRes) : null;
        if ($postRow && ($currentRole === 'admin' || strcasecmp((string)$postRow['author_name'], (string)$currentUsername) === 0)) {
            invex_query($con, "DELETE FROM `post_comments` WHERE `post_id` = $deleteId");
            invex_query($con, "DELETE FROM `posts` WHERE `post_id` = $deleteId");
            $_SESSION['flash_success'] = "Post deleted.";
        } else {
            $_SESSION['flash_error'] = "You do not have permission to delete this post.";
        }
        header("Location: posts.php");
        exit();
    }
}

// Filter by category
$filterCategory = trim($_GET['category'] ?? 'All');
$whereClause = "";
if ($filterCategory !== '' && $filterCategory !== 'All') {
    $safeFilter = invex_escape($con, $filterCategory);
    $whereClause = "WHERE `category` = '$safeFilter'";
}

$postsResult = invex_query($con, "SELECT * FROM `posts` $whereClause ORDER BY `post_id` DESC");
$postsList = [];
if ($postsResult) {
    while ($row = invex_fetch_assoc($postsResult)) {
        $postsList[] = $row;
    }
}

// Fetch comments grouped by post_id
$commentsByPost = [];
$cRes = invex_query($con, "SELECT * FROM `post_comments` ORDER BY `comment_id` ASC");
if ($cRes) {
    while ($cRow = invex_fetch_assoc($cRes)) {
        $pid = (int)$cRow['post_id'];
        $commentsByPost[$pid][] = $cRow;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Post &amp; Notice Board - Invex</title>
    <link rel="stylesheet" href="invex.css?v=7">
    <style>
        .post-layout {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 24px;
            align-items: start;
        }
        .filter-bar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .filter-chip {
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 0.84rem;
            font-weight: 600;
            text-decoration: none !important;
            border: 1px solid var(--invex-border);
            background: #ffffff;
            color: #475569;
            transition: all 0.15s ease;
        }
        .filter-chip:hover {
            border-color: #4f46e5;
            color: #4f46e5;
        }
        .filter-chip.active {
            background: #4f46e5;
            color: #ffffff !important;
            border-color: #4f46e5;
        }
        .post-feed {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .post-item {
            background: #ffffff;
            border: 1px solid var(--invex-border);
            border-radius: 12px;
            padding: 22px 24px;
            box-shadow: var(--invex-shadow-sm);
            transition: all 0.15s ease;
        }
        .post-item:hover {
            border-color: #cbd5e1;
            box-shadow: var(--invex-shadow);
        }
        .post-item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 10px;
        }
        .post-title {
            font-size: 1.12rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 6px 0;
        }
        .post-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.8rem;
            color: #64748b;
        }
        .post-cat-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 6px;
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .post-cat-badge.announcement { background: #eef2ff; color: #4338ca; }
        .post-cat-badge.stock-alert { background: #fef2f2; color: #b91c1c; }
        .post-cat-badge.supplier-update { background: #ecfdf5; color: #047857; }
        .post-cat-badge.order-request { background: #fffbeb; color: #b45309; }
        .post-content {
            color: #334155;
            font-size: 0.94rem;
            line-height: 1.65;
            margin: 12px 0 16px 0;
            white-space: pre-line;
        }
        .post-comments-section {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }
        .post-comment-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 12px;
            margin-bottom: 8px;
            font-size: 0.84rem;
        }
        .post-comment-meta {
            font-size: 0.75rem;
            color: #64748b;
            margin-bottom: 3px;
        }
        .post-comment-meta strong {
            color: #0f172a;
        }
        .post-comment-form {
            display: flex;
            gap: 8px;
            margin-top: 10px;
        }
        .post-comment-form input[type="text"] {
            padding: 7px 11px;
            font-size: 0.84rem;
        }
        .post-comment-form button {
            padding: 7px 14px;
            font-size: 0.82rem;
            white-space: nowrap;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .checkbox-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
            font-size: 0.88rem;
            color: #334155;
        }
        .checkbox-row input[type="checkbox"] {
            width: 16px;
            height: 16px;
        }
        @media (max-width: 960px) {
            .post-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Post &amp; Notice Board</h1>
                <p>Publish announcements, stock alerts, supplier updates, and discuss via comments across the Invex workspace.</p>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <div class="post-layout">
            <!-- Create Post Form -->
            <div class="invex-card" style="margin-bottom: 0;">
                <h2 style="font-size: 1.2rem; margin-bottom: 16px;">Create New Post</h2>
                <form method="POST" action="posts.php">
                    <?php if ($currentRole === 'guest'): ?>
                    <div class="form-group">
                        <label>Your Name</label>
                        <input type="text" name="author_name" placeholder="Enter your name" required>
                    </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label>Post Title</label>
                        <input type="text" name="title" placeholder="e.g. Restock Notice for Coffee Beans" required>
                    </div>

                    <div class="form-group">
                        <label>Category</label>
                        <select name="category" required>
                            <option value="Announcement">Announcement</option>
                            <option value="Stock Alert">Stock Alert</option>
                            <option value="Supplier Update">Supplier Update</option>
                            <option value="Order Request">Order Request</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Message Content</label>
                        <textarea name="content" rows="5" placeholder="Write your update, stock request, or announcement here..." required></textarea>
                    </div>

                    <label class="checkbox-row">
                        <input type="checkbox" name="notify_telegram" value="1">
                        <span>Also broadcast this post to Telegram</span>
                    </label>

                    <button type="submit" name="create_post" class="btn btn-primary" style="width: 100%;">Publish Post</button>
                </form>
            </div>

            <!-- Posts Feed with Comments -->
            <div>
                <div class="filter-bar">
                    <?php
                    $categories = ['All', 'Announcement', 'Stock Alert', 'Supplier Update', 'Order Request'];
                    foreach ($categories as $cat):
                        $isActive = ($filterCategory === $cat) ? 'active' : '';
                    ?>
                        <a href="posts.php?category=<?php echo urlencode($cat); ?>" class="filter-chip <?php echo $isActive; ?>">
                            <?php echo htmlspecialchars($cat); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="post-feed">
                    <?php if (count($postsList) > 0): ?>
                        <?php foreach ($postsList as $post):
                            $pid = (int)$post['post_id'];
                            $catSlug = strtolower(str_replace(' ', '-', $post['category']));
                            $postComments = $commentsByPost[$pid] ?? [];
                        ?>
                            <div class="post-item">
                                <div class="post-item-header">
                                    <div>
                                        <h3 class="post-title"><?php echo htmlspecialchars($post['title']); ?></h3>
                                        <div class="post-meta">
                                            <span class="post-cat-badge <?php echo htmlspecialchars($catSlug); ?>">
                                                <?php echo htmlspecialchars($post['category']); ?>
                                            </span>
                                            <span>Posted by <strong><?php echo htmlspecialchars($post['author_name']); ?></strong> (<?php echo htmlspecialchars(ucfirst($post['author_role'])); ?>)</span>
                                            <span>&bull;</span>
                                            <span><?php echo htmlspecialchars($post['created_at']); ?></span>
                                        </div>
                                    </div>
                                    <?php if ($currentRole === 'admin' || ($currentUsername && $currentUsername === $post['author_name'])): ?>
                                        <a href="posts.php?delete_post=<?php echo $pid; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this post?');">Delete</a>
                                    <?php endif; ?>
                                </div>
                                <p class="post-content"><?php echo htmlspecialchars($post['content']); ?></p>

                                <!-- Comments Thread for Post -->
                                <div class="post-comments-section">
                                    <?php if (count($postComments) > 0): ?>
                                        <?php foreach ($postComments as $pc): ?>
                                            <div class="post-comment-item">
                                                <div class="post-comment-meta">
                                                    <strong><?php echo htmlspecialchars($pc['author_name']); ?></strong>
                                                    (<?php echo htmlspecialchars(ucfirst($pc['author_role'])); ?>) &bull;
                                                    <?php echo htmlspecialchars($pc['created_at']); ?>
                                                </div>
                                                <div><?php echo htmlspecialchars($pc['comment_text']); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>

                                    <form method="POST" action="posts.php" class="post-comment-form">
                                        <input type="hidden" name="post_id" value="<?php echo $pid; ?>">
                                        <input type="text" name="comment_text" placeholder="Write a comment or reply..." required>
                                        <button type="submit" name="add_post_comment" class="btn btn-secondary">Comment</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="invex-card" style="text-align: center; color: #64748b;">
                            No posts found in this category. Create the first post using the form on the left.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <p>© 2024 Invex. All rights reserved.</p>
    </footer>
</body>
</html>
