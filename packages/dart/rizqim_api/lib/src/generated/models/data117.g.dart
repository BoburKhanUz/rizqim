// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data117.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data117 _$Data117FromJson(Map<String, dynamic> json) => Data117(
  branchId: (json['branch_id'] as num).toInt(),
  status: BranchStatus.fromJson(json['status'] as String),
  isOpenNow: json['is_open_now'] as bool,
  pause: json['pause'] == null
      ? null
      : Pause6.fromJson(json['pause'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data117ToJson(Data117 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'status': instance.status,
  'is_open_now': instance.isOpenNow,
  'pause': instance.pause,
  'server_time': instance.serverTime,
};
