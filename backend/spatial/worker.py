"""
Calculates one spatial analysis: JSON in on stdin, JSON out on stdout, progress ("P 40") on stderr.
Started by App\\Services\\Spatial\\Worker inside a queued job. It opens no port, no database and no address.
"""
import base64
import json
import platform
import sys
import warnings

import numpy as np

from engine.base import Projection, Refused, number, numbers, progress

METHOD_VERSION = "1.0"


def limit_memory(megabytes):
    """The system refuses more memory than this, whatever goes wrong."""
    size = int(megabytes) * 1024 * 1024
    if sys.platform != "win32":
        import resource
        resource.setrlimit(resource.RLIMIT_AS, (size, size))
        return
    import ctypes
    from ctypes import wintypes

    class Basic(ctypes.Structure):
        _fields_ = [("a", ctypes.c_int64), ("b", ctypes.c_int64), ("flags", wintypes.DWORD), ("c", ctypes.c_size_t), ("d", ctypes.c_size_t),
                    ("e", wintypes.DWORD), ("f", ctypes.c_size_t), ("g", wintypes.DWORD), ("h", wintypes.DWORD)]

    class Extended(ctypes.Structure):
        _fields_ = [("basic", Basic), ("io", ctypes.c_uint64 * 6), ("process_memory", ctypes.c_size_t), ("i", ctypes.c_size_t), ("j", ctypes.c_size_t), ("k", ctypes.c_size_t)]

    kernel = ctypes.WinDLL("kernel32", use_last_error=True)
    kernel.CreateJobObjectW.restype = kernel.GetCurrentProcess.restype = wintypes.HANDLE
    kernel.CreateJobObjectW.argtypes = [ctypes.c_void_p, wintypes.LPCWSTR]
    kernel.SetInformationJobObject.argtypes = [wintypes.HANDLE, ctypes.c_int, ctypes.c_void_p, wintypes.DWORD]
    kernel.AssignProcessToJobObject.argtypes = [wintypes.HANDLE, wintypes.HANDLE]
    job, info = kernel.CreateJobObjectW(None, None), Extended()
    info.basic.flags, info.process_memory = 0x100, size  # JOB_OBJECT_LIMIT_PROCESS_MEMORY
    if not (kernel.SetInformationJobObject(job, 9, ctypes.byref(info), ctypes.sizeof(info)) and kernel.AssignProcessToJobObject(job, kernel.GetCurrentProcess())):
        raise OSError(ctypes.get_last_error(), "The memory limit could not be set.")


def shapes_of(rows, projection):
    import shapely
    if not rows:
        return np.array([], object)
    return projection.to_metres(shapely.make_valid(shapely.from_wkb([base64.b64decode(r["wkb"]) for r in rows])))


def polygon_of(geometry, projection):
    import shapely
    return None if geometry is None else shapely.make_valid(projection.to_metres(shapely.from_geojson(json.dumps(geometry))))


def calculate(job):
    projection = Projection(*job["centre"])
    points = job["points"]
    v = np.array(points["value"], float)
    xy = np.column_stack(projection.forward(points["lng"], points["lat"])) if len(v) else np.empty((0, 2))
    settings, seed, most = job["settings"], int(job["seed"]), int(job["max_cells"])
    task = job["task"]
    if task != "geotiff" and not len(v):
        raise Refused("There are no results for this choice.")

    if task == "suggest":
        from engine.statistics import nearest, suggested_distance
        found = {"distance": suggested_distance(xy), "nearest_median": number(np.median(nearest(xy)))} if len(v) > 1 else {}
        if len(v) > 2:
            import shapely
            from engine.surface import suggested_cell
            hull = shapely.convex_hull(shapely.multipoints(xy))
            area = polygon_of(job.get("area"), projection)
            where = hull if area is None else shapely.intersection(area, hull)
            if where.area > 0:
                found["cell"] = suggested_cell(where.area, len(v), where.bounds, most)
                found["max_distance"] = number(3 * found["nearest_median"], 3)
        return found
    if task == "distribution":
        from engine.statistics import distribution
        return distribution(v, xy, settings)
    if task == "heatmap":
        from engine.surface import density
        return density(xy, v, settings, most)
    if task == "hotspots":
        from engine.statistics import hotspots
        return hotspots(v, xy, settings, seed)
    if task == "buffers":
        import shapely
        from engine.around import buffers
        if settings["around"] == "sites":
            own = [int(i) for i in job["source_sites"]]
            sources = shapely.points(xy[own])
        else:
            sources = shapes_of(job["sources"], projection) if settings["around"] != "drawn" else np.array([polygon_of(settings["shape"], projection)], object)
            own = [None] * len(sources)
        land = None
        if job.get("land") is not None:
            shapes = shapes_of(job["land"], projection)
            land = (shapes, [r["class"] for r in job["land"]], shapely.STRtree(shapes))
        return buffers(xy, v, sources, own, settings, land, projection)
    if task == "distance":
        from engine.around import distances
        return distances(xy, v, [{"key": t["key"], "shapes": shapes_of(t["shapes"], projection), "names": [r["name"] for r in t["shapes"]]} for t in job["targets"]], float(settings["search"]))

    from engine import surface
    if task == "geotiff":
        surface.geotiff(job["grid"], projection.proj4, job["tags"], job["path"])
        return {}
    area = polygon_of(job.get("area"), projection)
    result, grid, values, error, away, estimate = surface.interpolate(xy, v, area, settings, seed, most)
    log = result["log"]
    limit = settings.get("limit")
    chance = surface.exceedance(estimate, error, float(limit), log) if error is not None and limit is not None and (float(limit) > 0 or not log) else None
    result["limit"] = limit
    if task == "contours":
        result["contours"] = surface.contours(values, grid, settings["contours"], projection)
    if task == "zones":
        districts = [{"name": r["name"], "level": r["level"], "shape": s} for r, s in zip(job["districts"], shapes_of(job["districts"], projection))]
        result.update(surface.zones(values, grid, settings["breaks"], xy, v, result["area_km2"], away, estimate, error, log, projection, districts))
    result["grid"] = grid.pack(values=values, error=error, distance=away, chance=chance)
    return result


def software():
    from importlib.metadata import version
    return {"method": METHOD_VERSION, "python": platform.python_version(), **{name: version(name) for name in ("numpy", "scipy", "shapely", "contourpy", "pykrige", "rasterio")}}


def main():
    warnings.simplefilter("ignore")
    try:
        job = json.load(sys.stdin)
        limit_memory(job["max_memory_mb"])
        progress(5)
        answer = {"result": calculate(job), "software": software()}
    except Refused as refused:
        answer = {"refused": str(refused)}
    except MemoryError:
        answer = {"refused": "This analysis needs more memory than allowed. Use larger cells, fewer neighbours or fewer sites."}
    json.dump(answer, sys.stdout, allow_nan=False, separators=(",", ":"))


if __name__ == "__main__":
    main()
