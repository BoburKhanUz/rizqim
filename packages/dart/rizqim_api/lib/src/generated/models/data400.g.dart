// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data400.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data400 _$Data400FromJson(Map<String, dynamic> json) => Data400(
  bill: Bill4.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order7.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data400ToJson(Data400 instance) => <String, dynamic>{
  'bill': instance.bill,
  'order': instance.order,
};
