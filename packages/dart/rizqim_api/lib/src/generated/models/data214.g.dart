// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data214.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data214 _$Data214FromJson(Map<String, dynamic> json) => Data214(
  branchId: (json['branch_id'] as num).toInt(),
  weekendDays: (json['weekend_days'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  holidays: (json['holidays'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Data214ToJson(Data214 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'weekend_days': instance.weekendDays,
  'holidays': instance.holidays,
};
