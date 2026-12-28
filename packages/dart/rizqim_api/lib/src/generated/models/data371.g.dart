// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data371.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data371 _$Data371FromJson(Map<String, dynamic> json) => Data371(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data371ToJson(Data371 instance) => <String, dynamic>{
  'staff': instance.staff,
};
