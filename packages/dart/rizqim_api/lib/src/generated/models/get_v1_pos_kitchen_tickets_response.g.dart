// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_kitchen_tickets_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosKitchenTicketsResponse _$GetV1PosKitchenTicketsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PosKitchenTicketsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data435.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1PosKitchenTicketsResponseToJson(
  GetV1PosKitchenTicketsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
