// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cash2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cash2 _$Cash2FromJson(Map<String, dynamic> json) => Cash2(
  purchases: json['purchases'] as String,
  cashOut: json['cash_out'] as String,
  wages: json['wages'] as String,
  total: json['total'] as String,
  byCategory: (json['by_category'] as List<dynamic>)
      .map((e) => ByCategory.fromJson(e as Map<String, dynamic>))
      .toList(),
  tills: (json['tills'] as num).toInt(),
  drawer: Drawer.fromJson(json['drawer'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Cash2ToJson(Cash2 instance) => <String, dynamic>{
  'purchases': instance.purchases,
  'cash_out': instance.cashOut,
  'wages': instance.wages,
  'total': instance.total,
  'by_category': instance.byCategory,
  'tills': instance.tills,
  'drawer': instance.drawer,
};
