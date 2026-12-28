// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_returned_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidReturnedResponse
_$PostV1DispatchDeliveriesUuidReturnedResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidReturnedResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data41.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchDeliveriesUuidReturnedResponseToJson(
  PostV1DispatchDeliveriesUuidReturnedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
