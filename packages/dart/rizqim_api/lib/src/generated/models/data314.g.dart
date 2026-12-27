// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data314.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data314 _$Data314FromJson(Map<String, dynamic> json) => Data314(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  from: json['from'] as String,
  to: json['to'] as String,
  purchases: (json['purchases'] as List<dynamic>)
      .map((e) => Purchases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data314ToJson(Data314 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'from': instance.from,
  'to': instance.to,
  'purchases': instance.purchases,
};
