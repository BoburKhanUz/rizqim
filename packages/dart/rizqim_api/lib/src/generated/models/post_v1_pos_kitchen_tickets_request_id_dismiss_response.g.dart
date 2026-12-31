// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_kitchen_tickets_request_id_dismiss_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosKitchenTicketsRequestIdDismissResponse
_$PostV1PosKitchenTicketsRequestIdDismissResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosKitchenTicketsRequestIdDismissResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data457.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosKitchenTicketsRequestIdDismissResponseToJson(
  PostV1PosKitchenTicketsRequestIdDismissResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
