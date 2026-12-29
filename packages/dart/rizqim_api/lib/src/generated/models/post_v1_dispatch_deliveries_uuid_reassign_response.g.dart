// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_reassign_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidReassignResponse
_$PostV1DispatchDeliveriesUuidReassignResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidReassignResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data48.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchDeliveriesUuidReassignResponseToJson(
  PostV1DispatchDeliveriesUuidReassignResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
