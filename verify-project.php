<?php

/**
 * Project Verification Script
 * 
 * This script verifies that the RePHP Framework project is ready for GitHub upload
 */

echo "🔍 Verifying RePHP Framework Project...\n\n";

$checks = [];

// Check essential files
$essentialFiles = [
    'README.md' => 'Main documentation',
    'LICENSE' => 'MIT License file',
    'CONTRIBUTING.md' => 'Contribution guidelines',
    'CHANGELOG.md' => 'Version history',
    'composer.json' => 'PHP package configuration',
    '.gitignore' => 'Git ignore rules'
];

echo "📄 Checking Essential Files:\n";
foreach ($essentialFiles as $file => $description) {
    if (file_exists($file)) {
        echo "  ✅ $file - $description\n";
        $checks['files'][] = true;
    } else {
        echo "  ❌ $file - MISSING: $description\n";
        $checks['files'][] = false;
    }
}

// Check directories
$essentialDirs = [
    'src' => 'Framework source code',
    'docs' => 'Documentation',
    'examples' => 'Sample applications',
    'tests' => 'Test suite',
    'bin' => 'CLI tools'
];

echo "\n📁 Checking Essential Directories:\n";
foreach ($essentialDirs as $dir => $description) {
    if (is_dir($dir)) {
        $fileCount = count(glob($dir . '/*', GLOB_NOSORT));
        echo "  ✅ $dir/ - $description ($fileCount items)\n";
        $checks['dirs'][] = true;
    } else {
        echo "  ❌ $dir/ - MISSING: $description\n";
        $checks['dirs'][] = false;
    }
}

// Check composer.json content
echo "\n📦 Checking Composer Configuration:\n";
if (file_exists('composer.json')) {
    $composer = json_decode(file_get_contents('composer.json'), true);
    
    $composerChecks = [
        'name' => 'Package name',
        'description' => 'Package description',
        'license' => 'License type',
        'require' => 'Dependencies',
        'autoload' => 'Autoloading configuration'
    ];
    
    foreach ($composerChecks as $key => $description) {
        if (isset($composer[$key])) {
            echo "  ✅ $key - $description\n";
            $checks['composer'][] = true;
        } else {
            echo "  ❌ $key - MISSING: $description\n";
            $checks['composer'][] = false;
        }
    }
}

// Check example applications
echo "\n🎯 Checking Example Applications:\n";
$exampleApps = ['CounterApp', 'TodoApp', 'ChatApp'];
foreach ($exampleApps as $app) {
    $appDir = "examples/$app";
    if (is_dir($appDir)) {
        $phpFile = glob($appDir . '/*.php');
        $htmlFile = glob($appDir . '/*.html');
        
        if (!empty($phpFile) && !empty($htmlFile)) {
            echo "  ✅ $app - Complete (PHP + HTML)\n";
            $checks['examples'][] = true;
        } else {
            echo "  ⚠️  $app - Incomplete (missing files)\n";
            $checks['examples'][] = false;
        }
    } else {
        echo "  ❌ $app - Missing directory\n";
        $checks['examples'][] = false;
    }
}

// Check documentation
echo "\n📚 Checking Documentation:\n";
$docFiles = [
    'docs/API.md' => 'API Documentation',
    'docs/GettingStarted.md' => 'Getting Started Guide',
    'docs/Tutorials.md' => 'Tutorials',
    'docs/Deployment.md' => 'Deployment Guide'
];

foreach ($docFiles as $file => $description) {
    if (file_exists($file)) {
        $size = round(filesize($file) / 1024, 1);
        echo "  ✅ $file - $description ({$size}KB)\n";
        $checks['docs'][] = true;
    } else {
        echo "  ❌ $file - MISSING: $description\n";
        $checks['docs'][] = false;
    }
}

// Check Git status
echo "\n🔧 Checking Git Status:\n";
if (is_dir('.git')) {
    echo "  ✅ Git repository initialized\n";
    
    // Check if there are any uncommitted changes
    $status = shell_exec('git status --porcelain 2>/dev/null');
    if (empty(trim($status))) {
        echo "  ✅ All changes committed\n";
        $checks['git'][] = true;
    } else {
        echo "  ⚠️  Uncommitted changes detected\n";
        $checks['git'][] = false;
    }
    
    // Check current branch
    $branch = trim(shell_exec('git branch --show-current 2>/dev/null'));
    if ($branch === 'main') {
        echo "  ✅ On main branch\n";
        $checks['git'][] = true;
    } else {
        echo "  ⚠️  Current branch: $branch (should be 'main')\n";
        $checks['git'][] = false;
    }
} else {
    echo "  ❌ Git repository not initialized\n";
    $checks['git'][] = false;
}

// Calculate overall score
$totalChecks = 0;
$passedChecks = 0;

foreach ($checks as $category => $results) {
    $totalChecks += count($results);
    $passedChecks += count(array_filter($results));
}

$score = $totalChecks > 0 ? round(($passedChecks / $totalChecks) * 100) : 0;

echo "\n" . str_repeat("=", 50) . "\n";
echo "📊 VERIFICATION SUMMARY\n";
echo str_repeat("=", 50) . "\n";

if ($score >= 90) {
    echo "🎉 EXCELLENT! Project is ready for GitHub ($score% complete)\n";
    echo "✅ Your project is well-structured and ready to be published!\n";
} elseif ($score >= 75) {
    echo "👍 GOOD! Project is mostly ready ($score% complete)\n";
    echo "⚠️  Consider fixing the issues above before publishing.\n";
} elseif ($score >= 50) {
    echo "⚠️  NEEDS WORK! Project needs improvements ($score% complete)\n";
    echo "❌ Please address the missing components before publishing.\n";
} else {
    echo "❌ NOT READY! Project has significant issues ($score% complete)\n";
    echo "🔧 Major work needed before this can be published.\n";
}

echo "\nScore: $passedChecks/$totalChecks checks passed\n";

// Next steps
echo "\n🚀 NEXT STEPS:\n";
echo "1. Fix any issues shown above\n";
echo "2. Create a GitHub repository\n";
echo "3. Add remote: git remote add origin https://github.com/USERNAME/rephp-framework.git\n";
echo "4. Push code: git push -u origin main\n";
echo "5. Create first release (v1.0.0)\n";
echo "6. Add repository topics and description\n";
echo "7. Consider publishing to Packagist\n";

echo "\n📖 See setup-github.md for detailed instructions!\n";