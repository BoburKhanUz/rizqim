// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches6 _$Branches6FromJson(Map<String, dynamic> json) => Branches6(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  status: BranchStatus.fromJson(json['status'] as String),
  alertReady: json['alert_ready'] as bool,
);

Map<String, dynamic> _$Branches6ToJson(Branches6 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'status': instance.status,
  'alert_ready': instance.alertReady,
};
