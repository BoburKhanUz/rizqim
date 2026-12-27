// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data329.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data329 _$Data329FromJson(Map<String, dynamic> json) => Data329(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data329ToJson(Data329 instance) => <String, dynamic>{
  'staff': instance.staff,
};
