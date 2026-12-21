// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data301.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data301 _$Data301FromJson(Map<String, dynamic> json) => Data301(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data301ToJson(Data301 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
