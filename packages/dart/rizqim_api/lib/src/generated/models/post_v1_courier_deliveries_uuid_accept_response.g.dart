// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_deliveries_uuid_accept_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierDeliveriesUuidAcceptResponse
_$PostV1CourierDeliveriesUuidAcceptResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierDeliveriesUuidAcceptResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data38.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1CourierDeliveriesUuidAcceptResponseToJson(
  PostV1CourierDeliveriesUuidAcceptResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
