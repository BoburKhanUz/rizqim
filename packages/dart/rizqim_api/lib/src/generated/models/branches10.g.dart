// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches10 _$Branches10FromJson(Map<String, dynamic> json) => Branches10(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  status: BranchStatus.fromJson(json['status'] as String),
  alertReady: json['alert_ready'] as bool,
);

Map<String, dynamic> _$Branches10ToJson(Branches10 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'status': instance.status,
      'alert_ready': instance.alertReady,
    };
