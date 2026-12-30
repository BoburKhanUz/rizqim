// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data426.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data426 _$Data426FromJson(Map<String, dynamic> json) => Data426(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data426ToJson(Data426 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
