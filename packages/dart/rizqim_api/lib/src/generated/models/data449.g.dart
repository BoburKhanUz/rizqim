// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data449.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data449 _$Data449FromJson(Map<String, dynamic> json) => Data449(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data449ToJson(Data449 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
