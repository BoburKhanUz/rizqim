// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:io';

import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_owner_menu_imports_id_photos_n_response.dart';
import '../models/delete_v1_owner_menu_imports_id_response.dart';
import '../models/get_v1_owner_menu_imports_id_response.dart';
import '../models/get_v1_owner_menu_imports_open_response.dart';
import '../models/post_v1_owner_menu_imports_id_apply_response.dart';
import '../models/post_v1_owner_menu_imports_id_photos_n_response.dart';
import '../models/post_v1_owner_menu_imports_response.dart';
import '../models/v1_owner_menu_imports_id_apply_request_body.dart';

part 'owner_menu_from_photos_api.g.dart';

@RestApi()
abstract class OwnerMenuFromPhotosApi {
  factory OwnerMenuFromPhotosApi(Dio dio, {String? baseUrl}) =
      _OwnerMenuFromPhotosApi;

  /// Start an import.
  ///
  /// multipart/form-data: `photos[]`, 1 to 8 photos of a menu in its order (JPG, PNG or WebP, each at most 2 MB and.
  /// 2600 px on the long side). Each is read on its own; ask GET /owner/menu-imports/{id} every 2–3 seconds until `status`.
  /// is not `reading`. The store's open import, if any, is discarded. Send an Idempotency-Key. 429 `menu_photo_limit`: the.
  /// day's limit is used up; 429 without a reason: ten uploads a minute.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @MultiPart()
  @POST('/v1/owner/menu-imports')
  Future<PostV1OwnerMenuImportsResponse> menuImportStore({
    @Part(name: 'photos') required List<File> photos,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// The open import.
  ///
  /// The one that is being read, waits to be checked or has failed; `data: null` when there is none.
  @GET('/v1/owner/menu-imports/open')
  Future<GetV1OwnerMenuImportsOpenResponse> menuImportOpen();

  /// An import.
  ///
  /// `items`: the dishes of the photos read so far (`photos[].status` = `done`), in the order of the paper; empty once the.
  /// import is applied or discarded. `box`: where the dish's line is on its photo, as parts of its width and height.
  /// (approximate; null: not known). `price` null with a `reason` waits for a person: `unreadable` (`options`: empty,.
  /// or the one number that was read and is hardly this price, such as a bare 2024); `corrected` by hand or two prices for one thing.
  /// (`options`: what was seen, the newest first; then their other readings, 800 000 for 800); `zeros`, too many or too few of them.
  /// (`options`: the likely one, the one read; or the printed 800, then 800 000). `existing`: the menu has a dish of this name; `variant_id` and `price` only when one variant stands against.
  /// one. `photos[].reason`: `unreadable` (no menu can be read on it) or `unavailable` (nobody could read it).
  @GET('/v1/owner/menu-imports/{id}')
  Future<GetV1OwnerMenuImportsIdResponse> menuImportShow({
    @Path('id') required int id,
  });

  /// Throw an import away.
  ///
  /// Its pictures are deleted at once. 409 `menu_import_closed`: it is applied already.
  @DELETE('/v1/owner/menu-imports/{id}')
  Future<DeleteV1OwnerMenuImportsIdResponse> menuImportDestroy({
    @Path('id') required int id,
  });

  /// Put the checked list into the menu.
  ///
  /// `items`: the dishes to add (at most 300, each `key` once), as the person left them; they become active products.
  /// without a picture and without a stock count. A variant's `name` may be null when it is the only one. `prices`: new.
  /// prices of variants the menu has; `was`: the price the person saw. One of the two lists may be empty. All or nothing.
  /// Asked again, answers the first result and changes nothing; `already`: the import had been applied before this request.
  /// came, by an earlier one of this person or by somebody else. 409 `price_changed`: a price is no longer `was`.
  /// (`data.prices`: what they are now); `menu_import_reading`: a photo is still being read; `menu_import_closed`: the.
  /// import was discarded.
  @POST('/v1/owner/menu-imports/{id}/apply')
  Future<PostV1OwnerMenuImportsIdApplyResponse> menuImportApply({
    @Path('id') required int id,
    @Body() required V1OwnerMenuImportsIdApplyRequestBody body,
  });

  /// A photo of an import.
  ///
  /// The picture itself (image/jpeg), as the reader got it. 404 once it is deleted: when the import is discarded, or 30.
  /// days after it was made.
  @GET('/v1/owner/menu-imports/{id}/photos/{n}')
  @DioResponseType(ResponseType.stream)
  Stream<String> menuImportPhoto({
    @Path('id') required int id,
    @Path('n') required int n,
  });

  /// Take a photo again.
  ///
  /// multipart/form-data: `photo`, as in POST /owner/menu-imports. Takes the place of photo `n` with its dishes, and is.
  /// read anew. 409 `menu_import_closed`: applied or discarded. 429 `menu_photo_limit`: the import has asked for 16.
  /// readings; 429 without a reason: ten uploads a minute.
  ///
  /// [photo] - Maximum file size: 2048 kilobytes.
  @MultiPart()
  @POST('/v1/owner/menu-imports/{id}/photos/{n}')
  Future<PostV1OwnerMenuImportsIdPhotosNResponse> menuImportReplacePhoto({
    @Path('id') required int id,
    @Path('n') required int n,
    @Part(name: 'photo') required File photo,
  });

  /// Leave a photo out.
  ///
  /// Its dishes go too. 409 `menu_import_last_photo`: an import has at least one photo; `menu_import_closed`: applied or.
  /// discarded.
  @DELETE('/v1/owner/menu-imports/{id}/photos/{n}')
  Future<DeleteV1OwnerMenuImportsIdPhotosNResponse> menuImportRemovePhoto({
    @Path('id') required int id,
    @Path('n') required int n,
  });
}
