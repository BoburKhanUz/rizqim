// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_kitchen_tickets_request_id_claim_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosKitchenTicketsRequestIdClaimResponse
_$PostV1PosKitchenTicketsRequestIdClaimResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosKitchenTicketsRequestIdClaimResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data445.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosKitchenTicketsRequestIdClaimResponseToJson(
  PostV1PosKitchenTicketsRequestIdClaimResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
