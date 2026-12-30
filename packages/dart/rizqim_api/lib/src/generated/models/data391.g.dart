// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data391.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data391 _$Data391FromJson(Map<String, dynamic> json) => Data391(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data391ToJson(Data391 instance) => <String, dynamic>{
  'staff': instance.staff,
};
