// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data411.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data411 _$Data411FromJson(Map<String, dynamic> json) => Data411(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data411ToJson(Data411 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
