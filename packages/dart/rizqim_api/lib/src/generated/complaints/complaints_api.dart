// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_complaints_response.dart';
import '../models/post_v1_complaints_id_escalate_response.dart';
import '../models/post_v1_complaints_id_reply_response.dart';
import '../models/post_v1_complaints_response.dart';
import '../models/status.dart';
import '../models/v1_complaints_id_reply_request_body.dart';
import '../models/v1_complaints_request_body.dart';

part 'complaints_api.g.dart';

@RestApi()
abstract class ComplaintsApi {
  factory ComplaintsApi(Dio dio, {String? baseUrl}) = _ComplaintsApi;

  /// Get list of complaints based on user role.
  ///
  /// The owner's or manager's list needs `orders.view` and is their store's (a manager's: their branch's). `status`.
  /// keeps one state only (`pending`: waits for the store's answer; the panel's badge counts it). A customer's own.
  /// complaints carry `replies` (id, body, created_at): what RIZQIM's support wrote to them, oldest first.
  @GET('/v1/complaints')
  Future<GetV1ComplaintsResponse> complaintIndex({
    @Query('status') Status? status,
  });

  /// Customer files a complaint
  @POST('/v1/complaints')
  Future<PostV1ComplaintsResponse> complaintStore({
    @Body() required V1ComplaintsRequestBody body,
  });

  /// Customer escalates complaint to SuperAdmin
  @POST('/v1/complaints/{id}/escalate')
  Future<PostV1ComplaintsIdEscalateResponse> complaintEscalate({
    @Path('id') required String id,
  });

  /// Owner or Manager replies to the complaint.
  ///
  /// Needs `orders.manage`. Allowed while the complaint is `pending` (the first answer) or `owner_replied` (the.
  /// answer is corrected); once the customer escalated it or support closed it: 409 `complaint_not_open`.
  @POST('/v1/complaints/{id}/reply')
  Future<PostV1ComplaintsIdReplyResponse> complaintReply({
    @Path('id') required String id,
    @Body() required V1ComplaintsIdReplyRequestBody body,
  });
}
