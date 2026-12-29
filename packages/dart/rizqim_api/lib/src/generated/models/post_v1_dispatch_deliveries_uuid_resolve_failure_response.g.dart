// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_deliveries_uuid_resolve_failure_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchDeliveriesUuidResolveFailureResponse
_$PostV1DispatchDeliveriesUuidResolveFailureResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchDeliveriesUuidResolveFailureResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data50.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchDeliveriesUuidResolveFailureResponseToJson(
  PostV1DispatchDeliveriesUuidResolveFailureResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
