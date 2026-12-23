import {Sidebar} from './sidebar.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('Sidebar', () => {
    beforeEach(() => {
        globalThis.Cookies = require('js-cookie');
        document.cookie.split('; ').filter(Boolean).forEach((cookie) => Cookies.remove(cookie.split('=')[0]));
        document.body.innerHTML = '<div id="sidebar"></div>';
    });

    it('activate_givenStateCookie_remembersThatItIsOpen', () => {
        // Arrange
        let sidebar = new Sidebar({stateCookie: 'sidebar_state', sidebarSelector: '#sidebar'});

        // Act
        sidebar.activate();

        // Assert
        expect(document.querySelector('#sidebar').classList.contains('active')).toBe(true);
        expect(document.cookie).toBe('sidebar_state=1');
    });

    it('activate_givenNoStateCookie_writesNoCookie', () => {
        // Arrange
        let sidebar = new Sidebar({sidebarSelector: '#sidebar'});

        // Act
        sidebar.activate();

        // Assert
        expect(document.querySelector('#sidebar').classList.contains('active')).toBe(true);
        expect(document.cookie).toBe('');
    });
});
