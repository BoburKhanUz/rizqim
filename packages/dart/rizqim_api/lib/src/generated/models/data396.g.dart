// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data396.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data396 _$Data396FromJson(Map<String, dynamic> json) => Data396(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data396ToJson(Data396 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
