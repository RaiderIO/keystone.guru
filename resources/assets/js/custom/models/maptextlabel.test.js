import {createMapTextIcon, createMapTextLabel, renderMapTextLabel, trackMapTextScale} from './maptextlabel.ts';

const STYLE = {text: 'Wait here', color: '#ffffff', font_size: 12, align: 'left', background: false, rotation: null};

function render(style) {
    const label = createMapTextLabel();
    renderMapTextLabel(label, {...STYLE, ...style});

    return label;
}

describe('renderMapTextLabel', () => {
    it('renderMapTextLabel_givenMarkup_showsItAsText', () => {
        // Arrange
        const text = '<img src=x onerror="alert(1)"><b>bold</b> &amp;\nsecond line';

        // Act
        const label = render({text});

        // Assert
        expect(label.textContent).toBe(text);
        expect(label.children).toHaveLength(0);
    });

    it('renderMapTextLabel_givenAColourRunAndThenAnotherText_replacesTheEarlierContent', () => {
        // Arrange
        const label = render({text: 'a |cffff0000b|r'});
        const colorOfTheRun = label.querySelector('span')?.style.color;

        // Act
        renderMapTextLabel(label, {...STYLE, text: 'c'});

        // Assert
        expect(colorOfTheRun).toBe('rgb(255, 0, 0)');
        expect(label.innerHTML).toBe('c');
    });

    it('renderMapTextLabel_givenAStyle_appliesItAndReplacesTheEarlierOne', () => {
        // Arrange
        const label = render({align: 'right', background: true, rotation: 90});

        // Act
        renderMapTextLabel(label, {...STYLE, color: '#ff0000', font_size: 24, align: 'center', rotation: 30});

        // Assert
        expect([...label.classList]).toEqual(['map_text_label', 'map_text_label_center', expect.stringContaining('halo')]);
        expect(label.style.color).toBe('rgb(255, 0, 0)');
        expect(label.style.fontSize).toBe('24px');
        expect(label.style.getPropertyValue('--map-text-rotation')).toBe('-30deg');
    });

    it('renderMapTextLabel_givenAFontScale_multipliesTheFontSizeByIt', () => {
        expect(render({font_size: 24, font_scale: 2.5}).style.fontSize).toBe('60px');
    });

    it.each([
        ['#ffffff', false, 'map_text_label_halo_dark'],
        ['#101040', false, 'map_text_label_halo_light'],
        ['#ffffff', true, 'map_text_label_background'],
    ])('renderMapTextLabel_givenColor%sAndBackground%s_setsItOffAgainstTheMap', (color, background, expectedClass) => {
        expect(render({color, background}).classList.item(2)).toBe(expectedClass);
    });
});

describe('createMapTextIcon', () => {
    it('createMapTextIcon_givenALabel_showsThatVeryLabelAtThePosition', () => {
        // Arrange
        const label = render({});

        // Act
        const element = createMapTextIcon(label).createIcon();

        // Assert
        expect(element.querySelector('.map_text_label')).toBe(label);
        expect(element.style.marginLeft).toBe('0px');
        expect(element.style.width).toBe('');
    });
});

describe('trackMapTextScale', () => {
    const scaleOf = (leafletMap) => Number(leafletMap.getContainer().style.getPropertyValue('--map-text-scale'));

    it('trackMapTextScale_givenZooming_keepsTheTextInProportionToTheMap', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'), {crs: L.CRS.Simple, zoomAnimation: false}).setView([0, 0], 1);

        // Act
        trackMapTextScale(leafletMap);
        const initialScale = scaleOf(leafletMap);
        leafletMap.setZoom(3);

        // Assert: a map unit is 2 pixels at zoom level 1, and 8 at zoom level 3
        expect(initialScale).toBeCloseTo(2 / 2.185);
        expect(scaleOf(leafletMap)).toBeCloseTo(8 / 2.185);
    });

    it('trackMapTextScale_givenAZoomAnimation_scalesTowardsItsTargetFromTheStart', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'), {crs: L.CRS.Simple}).setView([0, 0], 1);
        trackMapTextScale(leafletMap);

        // Act
        leafletMap.fire('zoomanim', {center: L.latLng(0, 0), zoom: 2});

        // Assert
        expect(scaleOf(leafletMap)).toBeCloseTo(4 / 2.185);
    });

    it('trackMapTextScale_givenTheSameMapTwice_listensOnce', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'));
        const on = vi.spyOn(leafletMap, 'on');

        // Act
        trackMapTextScale(leafletMap);
        const listenerCount = on.mock.calls.length;
        trackMapTextScale(leafletMap);

        // Assert
        expect(listenerCount).toBeGreaterThan(0);
        expect(on.mock.calls).toHaveLength(listenerCount);
    });
});
