// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data361.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data361 _$Data361FromJson(Map<String, dynamic> json) => Data361(
  bill: Bill5.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order8.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data361ToJson(Data361 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
