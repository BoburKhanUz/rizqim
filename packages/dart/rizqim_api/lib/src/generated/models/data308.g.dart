// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data308.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data308 _$Data308FromJson(Map<String, dynamic> json) => Data308(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data308ToJson(Data308 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
