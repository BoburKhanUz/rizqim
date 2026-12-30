// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_fleet_courier_sync_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1FleetCourierSyncResponse _$PostV1FleetCourierSyncResponseFromJson(
  Map<String, dynamic> json,
) => PostV1FleetCourierSyncResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data68.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1FleetCourierSyncResponseToJson(
  PostV1FleetCourierSyncResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
