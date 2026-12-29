// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'status_history3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

StatusHistory3 _$StatusHistory3FromJson(Map<String, dynamic> json) =>
    StatusHistory3(
      fromStatus: json['from_status'] as String?,
      status: json['status'] as String,
      createdAt: json['created_at'] as String?,
    );

Map<String, dynamic> _$StatusHistory3ToJson(StatusHistory3 instance) =>
    <String, dynamic>{
      'from_status': instance.fromStatus,
      'status': instance.status,
      'created_at': instance.createdAt,
    };
