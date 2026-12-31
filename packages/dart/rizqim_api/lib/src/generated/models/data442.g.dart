// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data442.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data442 _$Data442FromJson(Map<String, dynamic> json) => Data442(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data442ToJson(Data442 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
