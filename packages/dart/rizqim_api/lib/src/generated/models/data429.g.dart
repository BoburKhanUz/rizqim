// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data429.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data429 _$Data429FromJson(Map<String, dynamic> json) => Data429(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data429ToJson(Data429 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
