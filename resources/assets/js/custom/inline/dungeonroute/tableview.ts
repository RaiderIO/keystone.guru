export interface TableViewColumn {
    name: string;
    width: string;
    className?: string;
    clickable?: boolean;
    defaultSearch?: string | number | string[];
}

/** The user whose routes a view lists. */
export interface TableViewUser {
    id: number;
}

/** Any of the views below, with the methods only some of them have. */
export type AnyTableView = TableView & {
    setUser?: (user: TableViewUser) => void;
    setTeamPublicKey?: (value: string | null) => void;
    getTeamPublicKey?: () => string | null;
    setIsUserModerator?: (value: boolean) => void;
    isUserModerator?: () => boolean;
    setCanRemoveOwnRoutes?: (value: boolean) => void
};

export class TableView {
    declare _columns: Record<string, TableViewColumn[]>;

    constructor() {
        this._columns = {};
    }

    getAjaxParameters(): Record<string, any> {
        return {};
    }

    getName() {
        return 'OVERWRITEME';
    }

    /**
     * Get the names of the columns that should be displayed for this TableView.
     */
    getColumns(view: string): TableViewColumn[] {
        return this._columns[view];
    }
}

export class RoutesTableView extends TableView {
    constructor() {
        super();
        this._columns = {
            list: [
                {name: 'dungeon', width: '15%'},
                {name: 'affixes', width: '15%'},
                {name: 'attributes', width: '15%'},
                {name: 'setup', width: '15%'},
                {name: 'author', width: '10%'},
                {name: 'enemy_forces', width: '5%'},
                {name: 'views', width: '5%'},
                {name: 'rating', width: '5%'},
            ],
            biglist: [
                {name: 'preview', width: '15%', clickable: false},
                {name: 'dungeon', width: '13%', className: 'd-none d-md-table-cell'},
                {name: 'features', width: '20%'},
                {name: 'author', width: '10%'},
                {name: 'enemy_forces', width: '5%'},
                {name: 'views', width: '5%'},
                {name: 'rating', width: '5%'},
            ]
        };
    }

    getName() {
        return 'routes';
    }
}

export class ProfileTableView extends TableView {
    constructor() {
        super();

        let defaultDungeonId = $('#dungeonroute_search_dungeon_id').val();

        this._columns = {
            list: [
                {name: 'title', width: '15%', className: 'pt-0 pb-0'},
                {name: 'dungeon', width: '15%', className: 'd-none d-sm-table-cell', defaultSearch: defaultDungeonId},
                {name: 'affixes', width: '15%', className: 'd-none d-lg-table-cell'},
                {name: 'author', width: '10%', className: 'd-none d-md-table-cell'},
                // {name: 'attributes', width: '15%', className: 'd-none d-lg-table-cell'},
                // {name: 'setup', width: '15%', className: 'd-none d-lg-table-cell'},
                {name: 'enemy_forces', width: '10%', className: 'd-none d-md-table-cell'},
                {name: 'views', width: '5%', className: 'd-none d-lg-table-cell'},
                {name: 'rating', width: '5%', className: 'd-none d-lg-table-cell'},
                {name: 'actions', width: '10%', clickable: false},
            ],
            biglist: [
                {name: 'preview', width: '15%', className: 'd-none d-md-table-cell', clickable: false},
                {name: 'title_description', width: '15%'},
                {name: 'dungeon', width: '13%', className: 'd-none d-md-table-cell', defaultSearch: defaultDungeonId},
                {name: 'features', width: '25%', className: 'd-none d-lg-table-cell'},
                {name: 'author', width: '10%', className: 'd-none d-md-table-cell'},
                {name: 'enemy_forces', width: '10%', className: 'd-none d-md-table-cell'},
                {name: 'views', width: '5%', className: 'd-none d-lg-table-cell'},
                {name: 'rating', width: '5%', className: 'd-none d-lg-table-cell'},
                {name: 'actions', width: '7%', clickable: false},
            ]
        };
    }

    getAjaxParameters(): Record<string, any> {
        return {mine: 1};
    }

    getName() {
        return 'profile';
    }
}

export class UserProfileTableView extends TableView {
    declare _user: TableViewUser | null;

    constructor() {
        super();

        this._user = null;
        let defaultDungeonId = $('#dungeonroute_search_dungeon_id').val();

        this._columns = {
            list: [
                {name: 'title', width: '15%', className: 'pt-0 pb-0'},
                {name: 'dungeon', width: '15%', defaultSearch: defaultDungeonId},
                {name: 'affixes', width: '15%', className: 'd-none d-lg-table-cell'},
                {name: 'attributes', width: '15%', className: 'd-none d-lg-table-cell'},
                // {name: 'setup', width: '15%', className: 'd-none d-lg-table-cell'},
                {name: 'enemy_forces', width: '10%'},
                {name: 'views', width: '5%', className: 'd-none d-md-table-cell'},
                {name: 'rating', width: '5%', className: 'd-none d-md-table-cell'},
            ],
            biglist: [
                {name: 'preview', width: '15%', clickable: false},
                {name: 'title_description', width: '15%'},
                {name: 'dungeon', width: '13%', className: 'd-none d-md-table-cell', defaultSearch: defaultDungeonId},
                {name: 'features', width: '25%', className: 'd-none d-lg-table-cell'},
                {name: 'enemy_forces', width: '10%'},
                {name: 'views', width: '5%', className: 'd-none d-md-table-cell'},
                {name: 'rating', width: '5%', className: 'd-none d-md-table-cell'},
            ]
        };
    }

    getAjaxParameters(): Record<string, any> {
        return {user_id: this._user!.id};
    }

    getName() {
        return 'userprofile';
    }

    /**
     * Sets the user for which we're viewing the profile
     */
    setUser(user: TableViewUser) {
        this._user = user;
    }
}

export class FavoritesTableView extends UserProfileTableView {
    constructor() {
        super();

        // I don't really like this solution but for now it works
        $('#dungeonroute_search_dungeon_id').val(-1);
    }

    getAjaxParameters(): Record<string, any> {
        return {favorites: 1};
    }

    getName() {
        return 'favorites';
    }
}

export class TeamTableView extends TableView {
    declare _teamPublicKey: string | null;
    declare _isUserModerator: boolean;
    declare _canRemoveOwnRoutes: boolean;

    constructor() {
        super();

        this._teamPublicKey = '';
        this._isUserModerator = false;
        this._canRemoveOwnRoutes = false;
    }

    /**
     * Set the team ID (for filtering purposes)
     */
    setTeamPublicKey(value: string | null) {
        this._teamPublicKey = value;
    }

    setIsUserModerator(value: boolean) {
        this._isUserModerator = value;
    }

    isUserModerator(): boolean {
        return this._isUserModerator;
    }

    /**
     * Whether the user may take the routes they wrote themselves out of the team.
     */
    setCanRemoveOwnRoutes(value: boolean) {
        this._canRemoveOwnRoutes = value;
    }

    /**
     * Gets the Id of the team that was set for this view.
     */
    getTeamPublicKey(): string | null {
        return this._teamPublicKey;
    }

    /**
     * Get the parameters when sending the AJAX request
     */
    getAjaxParameters(): {team_public_key: string | null} {
        return {team_public_key: this._teamPublicKey};
    }

    getColumns(view: string): TableViewColumn[] {
        let defaultDungeonId = $('#dungeonroute_search_dungeon_id').val();

        this._columns = {
            list: [
                {name: 'title', width: '15%'},
                {name: 'dungeon', width: '15%', className: 'd-none d-sm-table-cell', defaultSearch: defaultDungeonId},
                {name: 'key_level', width: '10%', className: 'd-none d-sm-table-cell'},
                {name: 'features', width: '25%', className: 'd-none d-md-table-cell'},
                // {name: 'setup', width: '15%'},
                {name: 'enemy_forces', width: '10%', className: 'd-none d-md-table-cell'},
                {name: 'author', width: '10%', className: 'd-none d-md-table-cell'},
            ],
            biglist: [
                {name: 'preview', width: '15%', className: 'd-none d-md-table-cell', clickable: false},
                {name: 'title_description', width: '15%'},
                {name: 'dungeon', width: '15%', className: 'd-none d-lg-table-cell', defaultSearch: defaultDungeonId},
                {name: 'key_level', width: '10%', className: 'd-none d-sm-table-cell'},
                {name: 'features', width: '25%', className: 'd-none d-md-table-cell'},
                {name: 'author', width: '10%', className: 'd-none d-lg-table-cell'},
            ]
        };

        if (this._isUserModerator || this._canRemoveOwnRoutes) {
            this._columns.list.push({name: 'addremoveroute', width: '15%', clickable: false});
            this._columns.biglist.push({name: 'addremoveroute', width: '15%', clickable: false});
        }

        return super.getColumns(view);
    }

    getName() {
        return 'team';
    }
}


export class TeamRoutePublishingTableView extends TableView {
    declare _teamPublicKey: string | null;
    declare _isUserModerator: boolean;

    constructor() {
        super();

        this._teamPublicKey = '';
        this._isUserModerator = false;
    }

    /**
     * Set the team ID (for filtering purposes)
     */
    setTeamPublicKey(value: string | null) {
        this._teamPublicKey = value;
    }

    setIsUserModerator(value: boolean) {
        this._isUserModerator = value;
    }

    /**
     * Gets the Id of the team that was set for this view.
     */
    getTeamPublicKey(): string | null {
        return this._teamPublicKey;
    }

    /**
     * Get the parameters when sending the AJAX request
     */
    getAjaxParameters(): {team_public_key: string | null} {
        return {team_public_key: this._teamPublicKey};
    }

    getColumns(view: string): TableViewColumn[] {
        let defaultDungeonId = $('#dungeonroute_search_dungeon_id').val();

        this._columns = {
            list: [
                {name: 'title', width: '15%'},
                {name: 'dungeon', width: '15%', className: 'd-none d-md-table-cell', defaultSearch: defaultDungeonId},
                {name: 'features', width: '25%', className: 'd-none d-lg-table-cell'},
                // {name: 'setup', width: '15%'},
                {name: 'enemy_forces', width: '10%', className: 'd-none d-md-table-cell'},
            ],
            biglist: [
                {name: 'preview', width: '15%', className: 'd-none d-md-table-cell', clickable: false},
                {name: 'title', width: '15%'},
                {name: 'dungeon', width: '15%', className: 'd-none d-lg-table-cell', defaultSearch: defaultDungeonId},
                {name: 'features', width: '25%', className: 'd-none d-lg-table-cell'},
            ]
        };

        // Push different columns based on if add mode is enabled or not
        if (this._isUserModerator) {
            this._columns.list.push({name: 'scheduling', width: '15%', clickable: false});
            this._columns.biglist.push({name: 'scheduling', width: '15%', clickable: false});
        }

        return super.getColumns(view);
    }

    getName() {
        return 'team_route_publishing';
    }
}
