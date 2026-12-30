// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data392.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data392 _$Data392FromJson(Map<String, dynamic> json) => Data392(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data392ToJson(Data392 instance) => <String, dynamic>{
  'staff': instance.staff,
};
