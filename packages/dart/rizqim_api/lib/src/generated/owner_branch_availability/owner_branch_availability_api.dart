// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_branch_variants_response.dart';
import '../models/post_v1_owner_branch_variants_response.dart';
import '../models/v1_owner_branch_variants_request_body.dart';

part 'owner_branch_availability_api.g.dart';

@RestApi()
abstract class OwnerBranchAvailabilityApi {
  factory OwnerBranchAvailabilityApi(Dio dio, {String? baseUrl}) =
      _OwnerBranchAvailabilityApi;

  /// List all products and variants with their branch override settings.
  ///
  /// A branch manager always gets their own branch; an owner and a store-wide manager (no branch) must send.
  /// `branch_id` (422 without it). Needs `menu.view`, `stoplist.manage` or `menu.manage`.
  ///
  /// [branchId] - Owner, store-wide manager: the branch to list (required). Ignored for a branch manager.
  @GET('/v1/owner/branch-variants')
  Future<GetV1OwnerBranchVariantsResponse> branchProductVariantIndex({
    @Query('branch_id') int? branchId,
  });

  /// Update or Create branch-specific overrides for a variant.
  ///
  /// Needs `stoplist.manage` or `menu.manage`. A branch manager writes their own branch whatever `branch_id` says; an.
  /// owner and a store-wide manager write the branch they name.
  @POST('/v1/owner/branch-variants')
  Future<PostV1OwnerBranchVariantsResponse> branchProductVariantUpdate({
    @Body() required V1OwnerBranchVariantsRequestBody body,
  });
}
