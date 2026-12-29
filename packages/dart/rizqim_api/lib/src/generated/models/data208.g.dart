// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data208.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data208 _$Data208FromJson(Map<String, dynamic> json) => Data208(
  sets: (json['sets'] as List<dynamic>)
      .map((e) => Sets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data208ToJson(Data208 instance) => <String, dynamic>{
  'sets': instance.sets,
};
