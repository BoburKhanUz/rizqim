// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data410.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data410 _$Data410FromJson(Map<String, dynamic> json) => Data410(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data410ToJson(Data410 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
