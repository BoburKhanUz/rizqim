// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_kitchen_tickets_request_id_printed_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosKitchenTicketsRequestIdPrintedResponse
_$PostV1PosKitchenTicketsRequestIdPrintedResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosKitchenTicketsRequestIdPrintedResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data456.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosKitchenTicketsRequestIdPrintedResponseToJson(
  PostV1PosKitchenTicketsRequestIdPrintedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
