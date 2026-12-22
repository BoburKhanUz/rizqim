// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data314.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data314 _$Data314FromJson(Map<String, dynamic> json) => Data314(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data314ToJson(Data314 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
