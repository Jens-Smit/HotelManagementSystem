import { Controller } from '@hotwired/stimulus';
import { logout } from '../lib/api.js';

/**
 * Logout-Button: Löscht die Token-Cookies serverseitig
 * und leitet auf die Startseite um.
 *
 * Markup:
 *   <button data-controller="logout" data-action="logout#logout">
 */
export default class extends Controller {
    async logout(event) {
        event.preventDefault();
        try {
            await logout();
        } finally {
            window.location.href = '/';
        }
    }
}
