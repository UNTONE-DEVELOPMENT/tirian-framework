// same as Map.groupBy, safari only has that since 17.4
export function groupBy(items, callback) {
    const groups = new Map();
    for (const item of items) {
        const key = callback(item);
        if (groups.has(key) === false) {
            groups.set(key, []);
        }
        groups.get(key).push(item);
    }
    return groups;
}

export function removeItemOnce(arr, value) {
    var index = arr.indexOf(value);
    if (index > -1) {
        arr.splice(index, 1);
    }
    return arr;
}

export function removeItemAll(arr, value) {
    var i = 0;
    while (i < arr.length) {
        if (arr[i] === value) {
            arr.splice(i, 1);
        } else {
            ++i;
        }
    }
    return arr;
}
