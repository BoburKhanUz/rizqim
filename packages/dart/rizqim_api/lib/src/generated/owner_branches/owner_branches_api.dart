// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_owner_branches_id_response.dart';
import '../models/get_v1_owner_branches_id_attached_response.dart';
import '../models/get_v1_owner_branches_id_response.dart';
import '../models/get_v1_owner_branches_response.dart';
import '../models/patch_v1_owner_branches_id_response.dart';
import '../models/post_v1_owner_branches_response.dart';
import '../models/v1_owner_branches_id_request_body.dart';
import '../models/v1_owner_branches_request_body.dart';

part 'owner_branches_api.g.dart';

@RestApi()
abstract class OwnerBranchesApi {
  factory OwnerBranchesApi(Dio dio, {String? baseUrl}) = _OwnerBranchesApi;

  /// The store's branches.
  ///
  /// Oldest first. A branch-bound caller gets their own branch only. `working_hours` is the daily window the branch.
  /// works by, in the store's timezone: its own, or the store's while it has none (`all_day`: round the clock, `open` and.
  /// `close` are null; `overnight`: closes after midnight). Customers order only in it; `is_open_now` is what checkout sees now (status, active flag and hours). Phase 8: `pause`, only in a store with the partner app: paused.
  /// (POST /owner/branches/{id}/pause; `status` is `temporarily_closed` meanwhile) until that moment, or null.
  @GET('/v1/owner/branches')
  Future<GetV1OwnerBranchesResponse> branchIndex();

  /// Create a branch.
  ///
  /// Owner only (settings.manage). Required as in the panel: `name`, `address`, `region_id`, `district_id` (of that.
  /// region), `latitude`, `longitude`. `open_time` and `close_time` ("HH:MM", both or neither): one daily window;.
  /// none = the store's hours, equal times = round the clock, closing before opening = overnight (e.g. 18:00–02:00).
  @POST('/v1/owner/branches')
  Future<PostV1OwnerBranchesResponse> branchStore({
    @Body() required V1OwnerBranchesRequestBody body,
  });

  /// One branch
  @GET('/v1/owner/branches/{id}')
  Future<GetV1OwnerBranchesIdResponse> branchShow({
    @Path('id') required int id,
  });

  /// Delete a branch.
  ///
  /// Owner only (settings.manage). Refused (422) for a branch that has orders, or the store's only branch: make it.
  /// inactive instead. P2-33: refused too while staff, unrevoked devices (terminals) or delivery zones are tied to it.
  /// (they would become store-wide); `data` carries their counts (`staff`, `devices`, `zones`).
  @DELETE('/v1/owner/branches/{id}')
  Future<DeleteV1OwnerBranchesIdResponse> branchDestroy({
    @Path('id') required int id,
  });

  /// Update a branch.
  ///
  /// Any subset of the create fields, plus `status` (active, inactive, temporarily_closed) and `is_active`.
  /// branches.manage: a branch-bound manager edits their own branch only (403 for another one).
  /// Phase 8: a `status` that is sent is one a person chose: it ends the branch's pause and stands, also.
  /// `temporarily_closed`, which a paused branch says already. Send it only when it was chosen.
  @PATCH('/v1/owner/branches/{id}')
  Future<PatchV1OwnerBranchesIdResponse> branchUpdate({
    @Path('id') required int id,
    @Body() V1OwnerBranchesIdRequestBody? body,
  });

  /// What hangs on a branch.
  ///
  /// Asked before it is made inactive: its staff, terminals not revoked (`devices`), delivery zones and open orders. Nothing of.
  /// them is touched by that; its zones stop catching customers. branches.manage: a branch-bound manager their own branch only.
  @GET('/v1/owner/branches/{id}/attached')
  Future<GetV1OwnerBranchesIdAttachedResponse> branchAttached({
    @Path('id') required int id,
  });
}
