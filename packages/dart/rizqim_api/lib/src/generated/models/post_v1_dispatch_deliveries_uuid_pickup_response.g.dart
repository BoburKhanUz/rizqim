// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_pickup_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidPickupResponse
_$PostV1DispatchDeliveriesUuidPickupResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidPickupResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data46.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchDeliveriesUuidPickupResponseToJson(
  PostV1DispatchDeliveriesUuidPickupResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
