// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data114.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data114 _$Data114FromJson(Map<String, dynamic> json) => Data114(
  branchId: (json['branch_id'] as num).toInt(),
  status: BranchStatus.fromJson(json['status'] as String),
  isOpenNow: json['is_open_now'] as bool,
  pause: json['pause'] == null
      ? null
      : Pause5.fromJson(json['pause'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data114ToJson(Data114 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'status': instance.status,
  'is_open_now': instance.isOpenNow,
  'pause': instance.pause,
  'server_time': instance.serverTime,
};
