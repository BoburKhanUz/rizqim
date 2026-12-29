// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_sync_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierSyncResponse _$PostV1CourierSyncResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierSyncResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data25.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1CourierSyncResponseToJson(
  PostV1CourierSyncResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
