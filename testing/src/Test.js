// what tasks and flows have in common
export class Test {
    // these have to have passed first, any that haven't run yet are run on the spot
    requires = [];
    // these aren't true any more once this one passes, like logging in after logging out
    undoes = [];

    // filled in by the run
    run = null;
    person = null;

    async Run() {
    }

    // the id from TEST_USERS of whoever is doing this
    get user() {
        return this.person.user;
    }

    // somebody else's id, 1 is the main user
    User(number) {
        return this.run.Person(number).user;
    }

    // runs a task or flow and returns what its Run() did, null when it didn't pass
    async Do(test, options = {}) {
        return await this.run.Do(test, options.as ?? this.person.number);
    }

    // what a task that already passed returned
    Result(test, options = {}) {
        const number = options.as ?? this.person.number;
        const done = this.run.Person(number).done.get(test);
        if (done === undefined || done.state !== "passed") {
            throw new Error(test.name + " hasn't passed for user " + number + ", add it to requires");
        }
        return done.result;
    }

    // ./harmony on the same database as the site, only when the site runs here
    async Harmony(...params) {
        return await this.run.Harmony(params);
    }
}
