<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for handling state persistence, synchronization, and change detection
 */
interface StateManagerInterface
{
    /**
     * Get component state for a session
     */
    public function getState(string $sessionId, string $componentId): array;

    /**
     * Set component state for a session
     */
    public function setState(string $sessionId, string $componentId, array $state): void;

    /**
     * Subscribe to state changes for a session
     */
    public function subscribeToChanges(string $sessionId, callable $callback): void;

    /**
     * Calculate the difference between two states
     */
    public function diffState(array $oldState, array $newState): array;

    /**
     * Get all state for a session
     */
    public function getSessionState(string $sessionId): array;

    /**
     * Clear state for a session
     */
    public function clearSessionState(string $sessionId): void;

    /**
     * Check if state exists for a component
     */
    public function hasState(string $sessionId, string $componentId): bool;

    /**
     * Get statistics about the state manager
     */
    public function getStats(): array;

    /**
     * Get backup state for a session
     */
    public function getBackupState(string $sessionId): ?array;

    /**
     * Restore state from backup
     */
    public function restoreState(string $sessionId, array $backupState): void;

    /**
     * Reset session to initial state
     */
    public function resetToInitialState(string $sessionId): void;

    /**
     * Clear all state for a session
     */
    public function clearSession(string $sessionId): void;
}