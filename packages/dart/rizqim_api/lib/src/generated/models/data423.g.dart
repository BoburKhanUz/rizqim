// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data423.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data423 _$Data423FromJson(Map<String, dynamic> json) => Data423(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data423ToJson(Data423 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
