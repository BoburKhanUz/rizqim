// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data349.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data349 _$Data349FromJson(Map<String, dynamic> json) => Data349(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data349ToJson(Data349 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
