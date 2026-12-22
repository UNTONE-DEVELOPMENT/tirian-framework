// default texts, replace any of these to change them
export const CropStrings = {
    title: "Crop image",
    cancel: "Cancel",
    skip: "Don't crop",
    confirm: "Crop",
    failed: "Failed to crop the image",
};

// ratio: width / height, any shape without it. shape: rectangle or circle, circle only changes the outline
// gives the cropped file, the original for "don't crop", or null when cancelled
export async function CropImage(file, options = {}) {
    // a canvas only keeps the first frame
    if (file.type === "image/gif") {
        return file;
    }

    // the canvas and popup are only downloaded once something gets cropped
    const { ImageCropper, ImageCropperOverlay } = await import("./image-cropper-overlay.js");
    const cropper = new ImageCropper(file, options);
    await cropper.Load();

    return await new Promise((resolve) => {
        new ImageCropperOverlay(cropper, options.title ?? CropStrings.title, resolve);
    });
}
