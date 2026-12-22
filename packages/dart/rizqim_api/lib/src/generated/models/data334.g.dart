// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data334.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data334 _$Data334FromJson(Map<String, dynamic> json) => Data334(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data334ToJson(Data334 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
