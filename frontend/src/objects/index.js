// php's data objects as real classes, so they can have their own functions
// @obj => class
const classes = new Map();

// AddObject("User", User), before anything reads data with users in it
export function AddObject(name, objectClass) {
    classes.set(name, objectClass);
}

// turns everything with an @obj into its class, also inside lists and other objects
export function ReadObjects(value) {
    if (classes.size === 0 || value === null || typeof value !== "object") {
        return value;
    }

    for (const key of Object.keys(value)) {
        value[key] = ReadObjects(value[key]);
    }

    const objectClass = classes.get(value["@obj"]);
    if (objectClass === undefined || value instanceof objectClass) {
        return value;
    }
    return Object.assign(Object.create(objectClass.prototype), value);
}
