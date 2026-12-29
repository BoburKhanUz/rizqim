// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_release_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidReleaseResponse
_$PostV1DispatchDeliveriesUuidReleaseResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidReleaseResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data49.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchDeliveriesUuidReleaseResponseToJson(
  PostV1DispatchDeliveriesUuidReleaseResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
