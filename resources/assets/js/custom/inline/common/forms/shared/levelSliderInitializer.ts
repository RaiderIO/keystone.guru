import {KeyLevelHandler} from '../../dungeonroute/handlers/keylevelhandler.ts';

export interface LevelSliderInitializerOptions {
    levelSelector: string;
    levelFrom: number;
    levelTo: number;
    keyLevelMinDefault: number;
    keyLevelMaxDefault: number;
}

export class LevelSliderInitializer {
    declare levelHandler: KeyLevelHandler;

    constructor(options: LevelSliderInitializerOptions) {
        // Level
        this.levelHandler = (new KeyLevelHandler(options.keyLevelMinDefault, options.keyLevelMaxDefault));


        this.levelHandler.apply(options.levelSelector, {
            min: options.keyLevelMinDefault,
            max: options.keyLevelMaxDefault,
            from: options.levelFrom,
            to: options.levelTo
        });
    }

    update(min: number, max: number) {
        this.levelHandler.update(min, max);
    }
}
