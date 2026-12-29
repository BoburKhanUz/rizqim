// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches7 _$Branches7FromJson(Map<String, dynamic> json) => Branches7(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  status: BranchStatus.fromJson(json['status'] as String),
  alertReady: json['alert_ready'] as bool,
);

Map<String, dynamic> _$Branches7ToJson(Branches7 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'status': instance.status,
  'alert_ready': instance.alertReady,
};
